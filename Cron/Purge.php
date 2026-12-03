<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\Cron;

use Mconnect\CspReportCollector\Model\Config;
use Mconnect\CspReportCollector\Model\ResourceModel\Report as ReportResource;
use Psr\Log\LoggerInterface;

class Purge
{
    /** @var Config */
    private $config;

    /** @var ReportResource */
    private $resource;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(Config $config, ReportResource $resource, LoggerInterface $logger)
    {
        $this->config = $config;
        $this->resource = $resource;
        $this->logger = $logger;
    }

    public function execute(): void
    {
        if (!$this->config->isEnabled()) {
            return;
        }
        try {
            $beforeUtc = gmdate('Y-m-d H:i:s', time() - $this->config->getRetentionDays() * 86400);
            $deleted = $this->resource->deleteOlderThan($beforeUtc);
            if ($deleted > 0) {
                $this->logger->info('Old CSP reports removed', ['rows' => $deleted, 'before_utc' => $beforeUtc]);
            }
        } catch (\Throwable $e) {
            $this->logger->error('CSP report purge failed: ' . $e->getMessage());
        }
    }
}
