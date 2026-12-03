<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\Model;

/**
 * Builds a csp_whitelist.xml entry for one blocked host. Policy ids are limited to the ones
 * Magento accepts (Magento\Csp\Model\Policy\FetchPolicy::POLICIES).
 */
class WhitelistSnippet
{
    private const ALLOWED = [
        'default-src', 'child-src', 'connect-src', 'font-src', 'frame-src', 'img-src', 'manifest-src',
        'media-src', 'object-src', 'script-src', 'style-src', 'base-uri', 'form-action', 'frame-ancestors',
    ];

    private const MAP = [
        'script-src-elem' => 'script-src',
        'script-src-attr' => 'script-src',
        'style-src-elem' => 'style-src',
        'style-src-attr' => 'style-src',
        'worker-src' => 'child-src',
        'prefetch-src' => 'default-src',
    ];

    private const KEYWORDS = ['inline', 'eval', 'wasm-eval', 'unknown', 'self', 'trusted-types-sink', 'trusted-types-policy'];

    private const SCHEMES = ['data', 'blob', 'mediastream', 'filesystem', 'ws', 'wss'];

    /** True when the blocked value is inline code or eval, which a host entry cannot allow. */
    public function isKeyword(string $host): bool
    {
        return in_array($host, self::KEYWORDS, true);
    }

    public function mapDirective(string $directive): ?string
    {
        $directive = self::MAP[$directive] ?? $directive;
        return in_array($directive, self::ALLOWED, true) ? $directive : null;
    }

    /**
     * Returns '' when no host entry can be built (keywords, or only non-fetch directives).
     *
     * @param string[] $directives
     */
    public function build(string $host, array $directives): string
    {
        if ($host === '' || $this->isKeyword($host)) {
            return '';
        }
        $value = in_array($host, self::SCHEMES, true) ? $host . ':' : $host;
        $id = trim((string)preg_replace('/[^a-z0-9]+/', '_', strtolower($host)), '_');
        if ($id === '') {
            return '';
        }

        $policies = [];
        foreach ($directives as $directive) {
            $mapped = $this->mapDirective((string)$directive);
            if ($mapped !== null) {
                $policies[$mapped] = true;
            }
        }
        if (!$policies) {
            return '';
        }
        ksort($policies);

        $esc = static function (string $text): string {
            return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        };

        $lines = [];
        $lines[] = '<?xml version="1.0"?>';
        $lines[] = '<csp_whitelist xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" '
            . 'xsi:noNamespaceSchemaLocation="urn:magento:module:Magento_Csp:etc/csp_whitelist.xsd">';
        $lines[] = '    <policies>';
        foreach (array_keys($policies) as $policyId) {
            $lines[] = '        <policy id="' . $esc($policyId) . '">';
            $lines[] = '            <values>';
            $lines[] = '                <value id="' . $esc($id) . '" type="host">' . $esc($value) . '</value>';
            $lines[] = '            </values>';
            $lines[] = '        </policy>';
        }
        $lines[] = '    </policies>';
        $lines[] = '</csp_whitelist>';
        return implode("\n", $lines) . "\n";
    }
}
