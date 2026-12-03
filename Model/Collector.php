<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\Model;

use Magento\Framework\App\CacheInterface;
use Mconnect\CspReportCollector\Model\ResourceModel\Report as ReportResource;

/**
 * Filters parsed violations and stores them, one row per area + directive + blocked host + page path.
 */
class Collector
{
    public const AREA_STOREFRONT = 'storefront';
    public const AREA_ADMIN = 'admin';

    private const ROW_COUNT_CACHE_KEY = 'mconnect_csp_row_count';
    private const ROW_COUNT_CACHE_TTL = 300;

    /** @var Config */
    private $config;

    /** @var ReportParser */
    private $parser;

    /** @var StoreDomains */
    private $storeDomains;

    /** @var ReportResource */
    private $resource;

    /** @var CacheInterface */
    private $cache;

    public function __construct(
        Config $config,
        ReportParser $parser,
        StoreDomains $storeDomains,
        ReportResource $resource,
        CacheInterface $cache
    ) {
        $this->config = $config;
        $this->parser = $parser;
        $this->storeDomains = $storeDomains;
        $this->resource = $resource;
        $this->cache = $cache;
    }

    /**
     * Returns the number of violations stored or counted.
     */
    public function collect(string $body, string $area): int
    {
        $area = $area === self::AREA_ADMIN ? self::AREA_ADMIN : self::AREA_STOREFRONT;
        $rows = $this->parser->parse($body);
        if (!$rows) {
            return 0;
        }

        $nowUtc = gmdate('Y-m-d H:i:s');
        $full = $this->isTableFull();
        $checkoutPaths = $this->config->getCheckoutPaths();
        $stored = 0;

        foreach ($rows as $row) {
            if ($this->config->isIgnoreExtensions() && $this->parser->isFromExtension($row)) {
                continue;
            }
            if ($this->config->isOwnDomainsOnly() && !$this->storeDomains->isOwnHost((string)$row['document_host'])) {
                continue;
            }

            $key = sha1($area . '|' . $row['directive'] . '|' . $row['blocked_host'] . '|' . $row['document_path']);
            if ($full) {
                $this->resource->touch($key, $nowUtc);
                $stored++;
                continue;
            }

            $this->resource->upsert([
                'report_key' => $key,
                'area' => $area,
                'directive' => $row['directive'],
                'blocked_host' => mb_substr((string)$row['blocked_host'], 0, 255),
                'blocked_url' => $row['blocked_url'],
                'document_host' => mb_substr((string)$row['document_host'], 0, 255),
                'document_path' => $row['document_path'],
                'source_file' => $row['source_file'],
                'line_number' => $row['line_number'],
                'disposition' => $row['disposition'],
                'is_checkout' => $area === self::AREA_STOREFRONT
                    && $this->isCheckoutPath((string)$row['document_path'], $checkoutPaths) ? 1 : 0,
                'alert_state' => 0,
                'hit_count' => 1,
                'first_seen_at' => $nowUtc,
                'last_seen_at' => $nowUtc,
            ]);
            $stored++;
        }
        return $stored;
    }

    /**
     * @param string[] $checkoutPaths
     */
    public function isCheckoutPath(string $path, array $checkoutPaths): bool
    {
        $path = strtolower($path);
        foreach ($checkoutPaths as $fragment) {
            if ($fragment !== '' && strpos($path, $fragment) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * The row count is cached for five minutes so the endpoint does not count the table on every request.
     */
    private function isTableFull(): bool
    {
        $cached = $this->cache->load(self::ROW_COUNT_CACHE_KEY);
        if ($cached === false || $cached === null || $cached === '') {
            $count = $this->resource->countAll();
            $this->cache->save((string)$count, self::ROW_COUNT_CACHE_KEY, [], self::ROW_COUNT_CACHE_TTL);
        } else {
            $count = (int)$cached;
        }
        return $count >= $this->config->getMaxRows();
    }
}
