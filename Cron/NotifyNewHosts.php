<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\Cron;

use Mconnect\CspReportCollector\Model\AlertSender;
use Mconnect\CspReportCollector\Model\Config;
use Mconnect\CspReportCollector\Model\ResourceModel\Report as ReportResource;
use Psr\Log\LoggerInterface;

/**
 * Emails once when a host is blocked on a checkout page for the first time.
 * With the alert switched off, pending checkout rows are marked as handled so that
 * switching it on later does not send a backlog.
 */
class NotifyNewHosts
{
    private const MAX_HOSTS_PER_RUN = 50;

    /** @var Config */
    private $config;

    /** @var ReportResource */
    private $resource;

    /** @var AlertSender */
    private $alertSender;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        Config $config,
        ReportResource $resource,
        AlertSender $alertSender,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->resource = $resource;
        $this->alertSender = $alertSender;
        $this->logger = $logger;
    }

    public function execute(): void
    {
        if (!$this->config->isEnabled()) {
            return;
        }
        try {
            if (!$this->config->isAlertEnabled()) {
                $this->resource->markAllHandled();
                return;
            }
            $pending = $this->resource->getPendingCheckoutHosts(self::MAX_HOSTS_PER_RUN);
            $newHosts = [];
            foreach ($pending as $host) {
                $host = (string)$host;
                if (!$this->resource->isKnownCheckoutHost($host)) {
                    $newHosts[$host] = $this->resource->getPendingRowsForHost($host);
                }
            }
            if ($newHosts) {
                // One attempt per host. A failed send is logged by the sender and not retried,
                // so a broken mail setup does not resend the same list every 10 minutes.
                $this->alertSender->sendNewHosts($newHosts);
            }
            foreach ($pending as $host) {
                $this->resource->markHostHandled((string)$host);
            }
        } catch (\Throwable $e) {
            $this->logger->error('CSP new host alert failed: ' . $e->getMessage());
        }
    }
}
