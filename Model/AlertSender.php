<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\Model;

use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Store\Model\Store;
use Psr\Log\LoggerInterface;

class AlertSender
{
    public const TEMPLATE_NEW_HOST = 'mconnect_csp_report_collector_new_host';

    /** @var TransportBuilder */
    private $transportBuilder;

    /** @var Config */
    private $config;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(TransportBuilder $transportBuilder, Config $config, LoggerInterface $logger)
    {
        $this->transportBuilder = $transportBuilder;
        $this->config = $config;
        $this->logger = $logger;
    }

    /**
     * @param array<string, array<int, array<string, mixed>>> $hosts host => sample rows
     */
    public function sendNewHosts(array $hosts): bool
    {
        $recipients = $this->config->getRecipients();
        if (!$recipients) {
            $this->logger->warning('No alert recipient configured and no General Contact email set');
            return false;
        }

        $lines = [];
        foreach ($hosts as $host => $rows) {
            $lines[] = (string)$host;
            foreach ($rows as $row) {
                $sample = (string)($row['blocked_url'] ?? '');
                $lines[] = '  ' . (string)($row['directive'] ?? '') . ' on ' . (string)($row['document_path'] ?? '')
                    . ($sample !== '' ? ' (' . $sample . ')' : '');
            }
        }

        try {
            $this->transportBuilder
                ->setTemplateIdentifier(self::TEMPLATE_NEW_HOST)
                ->setTemplateOptions([
                    'area' => FrontNameResolver::AREA_CODE,
                    'store' => Store::DEFAULT_STORE_ID,
                ])
                ->setTemplateVars([
                    'host_count' => (string)count($hosts),
                    'hosts' => implode("\n", $lines),
                ])
                ->setFromByScope($this->config->getSenderIdentity(), Store::DEFAULT_STORE_ID);
            foreach ($recipients as $email) {
                $this->transportBuilder->addTo($email);
            }
            $this->transportBuilder->getTransport()->sendMessage();
            $this->logger->info('New checkout host alert sent', [
                'hosts' => implode(',', array_keys($hosts)),
                'to' => implode(',', $recipients),
            ]);
            return true;
        } catch (\Throwable $e) {
            $this->logger->error('New checkout host alert failed: ' . $e->getMessage());
            return false;
        }
    }
}
