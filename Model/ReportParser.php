<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\Model;

/**
 * Turns a CSP report request body into normalized violation rows.
 *
 * Accepts the legacy report-uri format ({"csp-report": {...}}, kebab-case keys) and the
 * Reporting API format sent to report-to ([{"type": "csp-violation", "body": {...}}], camelCase keys).
 * Query strings and fragments are removed from every URL. Script samples are not kept.
 */
class ReportParser
{
    public const MAX_REPORTS_PER_REQUEST = 20;

    private const EXTENSION_SCHEMES = [
        'chrome-extension',
        'moz-extension',
        'safari-extension',
        'safari-web-extension',
        'ms-browser-extension',
        'edge-extension',
    ];

    /**
     * @param string $body
     * @return array<int, array<string, mixed>>
     */
    public function parse(string $body): array
    {
        $data = json_decode($body, true);
        if (!is_array($data)) {
            return [];
        }

        $raw = [];
        if (isset($data['csp-report']) && is_array($data['csp-report'])) {
            $raw[] = $this->fromLegacy($data['csp-report']);
        } elseif (isset($data['body']) && is_array($data['body'])) {
            $raw[] = $this->fromReportingApi($data);
        } else {
            foreach ($data as $item) {
                if (count($raw) >= self::MAX_REPORTS_PER_REQUEST) {
                    break;
                }
                if (!is_array($item)) {
                    continue;
                }
                if (isset($item['csp-report']) && is_array($item['csp-report'])) {
                    $raw[] = $this->fromLegacy($item['csp-report']);
                } elseif (isset($item['body']) && is_array($item['body'])) {
                    $raw[] = $this->fromReportingApi($item);
                }
            }
        }

        $result = [];
        foreach ($raw as $report) {
            if ($report === null) {
                continue;
            }
            $normalized = $this->normalize($report);
            if ($normalized !== null) {
                $result[] = $normalized;
            }
        }
        return $result;
    }

    /**
     * True when the blocked URL or the source file belongs to a browser extension.
     *
     * @param array<string, mixed> $row
     */
    public function isFromExtension(array $row): bool
    {
        foreach ([(string)$row['blocked_scheme'], (string)$row['source_scheme']] as $scheme) {
            if ($scheme !== '' && in_array($scheme, self::EXTENSION_SCHEMES, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<string, mixed> $report
     * @return array<string, string>|null
     */
    private function fromLegacy(array $report): ?array
    {
        return [
            'document' => $this->str($report, 'document-uri'),
            'blocked' => $this->str($report, 'blocked-uri'),
            'effective' => $this->str($report, 'effective-directive'),
            'violated' => $this->str($report, 'violated-directive'),
            'source' => $this->str($report, 'source-file'),
            'line' => $this->str($report, 'line-number'),
            'disposition' => $this->str($report, 'disposition'),
        ];
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, string>|null
     */
    private function fromReportingApi(array $item): ?array
    {
        if (isset($item['type']) && $item['type'] !== 'csp-violation') {
            return null;
        }
        $body = $item['body'];
        $document = $this->str($body, 'documentURL');
        if ($document === '' && isset($item['url']) && is_string($item['url'])) {
            $document = $item['url'];
        }
        return [
            'document' => $document,
            'blocked' => $this->str($body, 'blockedURL'),
            'effective' => $this->str($body, 'effectiveDirective'),
            'violated' => $this->str($body, 'violatedDirective'),
            'source' => $this->str($body, 'sourceFile'),
            'line' => $this->str($body, 'lineNumber'),
            'disposition' => $this->str($body, 'disposition'),
        ];
    }

    /**
     * @param array<string, string> $report
     * @return array<string, mixed>|null
     */
    private function normalize(array $report): ?array
    {
        $directive = $report['effective'] !== '' ? $report['effective'] : $report['violated'];
        $directive = strtolower(trim((string)strtok($directive, ' ')));
        if (!preg_match('/^[a-z][a-z-]{1,40}$/', $directive)) {
            return null;
        }

        $document = $this->splitUrl($report['document']);
        if ($document === null || $document['host'] === '') {
            return null;
        }

        $blocked = $this->blocked($report['blocked']);
        $source = $this->splitUrl($report['source']);

        $line = (int)$report['line'];
        $disposition = strtolower($report['disposition']);

        return [
            'directive' => $directive,
            'blocked_host' => $blocked['host'],
            'blocked_url' => $blocked['url'],
            'blocked_scheme' => $blocked['scheme'],
            'document_host' => $document['host'],
            'document_path' => mb_substr($document['path'], 0, 255),
            'source_file' => $source !== null ? mb_substr($source['url'], 0, 1024) : '',
            'source_scheme' => $source !== null ? $source['scheme'] : '',
            'line_number' => $line > 0 ? $line : null,
            'disposition' => in_array($disposition, ['enforce', 'report'], true) ? $disposition : '',
        ];
    }

    /**
     * Blocked value can be a URL, a scheme only ("data", "blob:https://...") or a keyword
     * ("inline", "eval", "wasm-eval", "trusted-types-sink", "self").
     *
     * @return array<string, string>
     */
    private function blocked(string $value): array
    {
        $value = trim($value);
        if ($value === '') {
            return ['host' => 'unknown', 'url' => '', 'scheme' => ''];
        }
        $url = $this->splitUrl($value);
        if ($url !== null && $url['host'] !== '') {
            return ['host' => $url['hostport'], 'url' => mb_substr($url['url'], 0, 1024), 'scheme' => $url['scheme']];
        }
        $lower = strtolower($value);
        $colon = strpos($lower, ':');
        $keyword = $colon !== false ? substr($lower, 0, $colon) : $lower;
        $keyword = trim($keyword, "' ");
        if (!preg_match('/^[a-z][a-z0-9+.-]{0,40}$/', $keyword)) {
            $keyword = 'unknown';
        }
        return ['host' => $keyword, 'url' => '', 'scheme' => $colon !== false ? $keyword : ''];
    }

    /**
     * @return array<string, string>|null
     */
    private function splitUrl(string $value): ?array
    {
        $value = trim($value);
        if ($value === '' || strlen($value) > 4096) {
            return null;
        }
        $parts = parse_url($value);
        if (!is_array($parts) || empty($parts['scheme'])) {
            return null;
        }
        $scheme = strtolower((string)$parts['scheme']);
        $host = isset($parts['host']) ? strtolower((string)$parts['host']) : '';
        if ($host !== '' && !preg_match('/^[a-z0-9.\-_\[\]:]{1,253}$/', $host)) {
            return null;
        }
        $hostport = $host;
        if ($host !== '' && isset($parts['port'])) {
            $hostport .= ':' . (int)$parts['port'];
        }
        $path = isset($parts['path']) && $parts['path'] !== '' ? (string)$parts['path'] : '/';
        $url = $host !== '' ? $scheme . '://' . $hostport . $path : $scheme . ':';
        return ['scheme' => $scheme, 'host' => $host, 'hostport' => $hostport, 'path' => $path, 'url' => $url];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function str(array $data, string $key): string
    {
        if (!isset($data[$key])) {
            return '';
        }
        $value = $data[$key];
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (string)$value;
        }
        return '';
    }
}
