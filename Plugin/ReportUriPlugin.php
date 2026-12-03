<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\Plugin;

use Magento\Csp\Api\Data\ModeConfiguredInterface;
use Magento\Csp\Api\ModeConfigManagerInterface;
use Magento\Csp\Model\Mode\Data\ModeConfiguredFactory;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Mconnect\CspReportCollector\Model\Config;
use Mconnect\CspReportCollector\Model\EndpointUrl;
use Psr\Log\LoggerInterface;

/**
 * Fills Magento's CSP report URI with this module's endpoint when the store has none for the
 * current page and the matching setting is on. Never replaces a report URI the store set itself.
 */
class ReportUriPlugin
{
    /** @var Config */
    private $config;

    /** @var EndpointUrl */
    private $endpointUrl;

    /** @var State */
    private $state;

    /** @var ModeConfiguredFactory */
    private $modeConfiguredFactory;

    /** @var LoggerInterface */
    private $logger;

    /** @var array<string, string|null> */
    private $urls = [];

    public function __construct(
        Config $config,
        EndpointUrl $endpointUrl,
        State $state,
        ModeConfiguredFactory $modeConfiguredFactory,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->endpointUrl = $endpointUrl;
        $this->state = $state;
        $this->modeConfiguredFactory = $modeConfiguredFactory;
        $this->logger = $logger;
    }

    /**
     * @param ModeConfigManagerInterface $subject
     * @param ModeConfiguredInterface $result
     * @return ModeConfiguredInterface
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterGetConfigured(
        ModeConfigManagerInterface $subject,
        ModeConfiguredInterface $result
    ): ModeConfiguredInterface {
        if ($result->getReportUri() !== null && $result->getReportUri() !== '') {
            return $result;
        }
        try {
            $url = $this->getUrlForArea((string)$this->state->getAreaCode());
            if ($url === null) {
                return $result;
            }
            return $this->modeConfiguredFactory->create([
                'reportOnly' => $result->isReportOnly(),
                'reportUri' => $url,
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('Could not set the CSP report URI: ' . $e->getMessage());
            return $result;
        }
    }

    private function getUrlForArea(string $area): ?string
    {
        if (array_key_exists($area, $this->urls)) {
            return $this->urls[$area];
        }
        $url = null;
        if ($area === Area::AREA_FRONTEND && $this->config->isReportUriStorefront()) {
            $url = $this->endpointUrl->getStorefrontUrl();
        } elseif ($area === Area::AREA_ADMINHTML && $this->config->isReportUriAdmin()) {
            $url = $this->endpointUrl->getAdminUrl();
        }
        $this->urls[$area] = $url;
        return $url;
    }
}
