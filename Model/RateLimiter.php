<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\Model;

use Magento\Framework\App\CacheInterface;

/**
 * Fixed one-minute window per IP address, kept in the Magento cache.
 */
class RateLimiter
{
    private const PREFIX = 'mconnect_csp_rl_';

    /** @var CacheInterface */
    private $cache;

    public function __construct(CacheInterface $cache)
    {
        $this->cache = $cache;
    }

    /**
     * Counts this request and returns false when the IP address went over the limit.
     */
    public function allow(string $ip, int $limitPerMinute): bool
    {
        if ($limitPerMinute <= 0) {
            return true;
        }
        $key = self::PREFIX . sha1($ip) . '_' . (int)floor(time() / 60);
        $count = (int)$this->cache->load($key) + 1;
        $this->cache->save((string)$count, $key, [], 120);
        return $count <= $limitPerMinute;
    }
}
