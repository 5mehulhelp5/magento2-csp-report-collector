<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Mconnect\CspReportCollector\Model\Config;
use Mconnect\CspReportCollector\Model\EndpointUrl;
use Mconnect\CspReportCollector\Model\ResourceModel\Report as ReportResource;

class Reports implements ArgumentInterface
{
    public const PAGE_SIZE = 50;

    /** @var ReportResource */
    private $resource;

    /** @var RequestInterface */
    private $request;

    /** @var UrlInterface */
    private $urlBuilder;

    /** @var TimezoneInterface */
    private $timezone;

    /** @var Config */
    private $config;

    /** @var EndpointUrl */
    private $endpointUrl;

    /** @var ScopeConfigInterface */
    private $scopeConfig;

    /** @var AuthorizationInterface */
    private $authorization;

    /** @var int|null */
    private $total;

    public function __construct(
        ReportResource $resource,
        RequestInterface $request,
        UrlInterface $urlBuilder,
        TimezoneInterface $timezone,
        Config $config,
        EndpointUrl $endpointUrl,
        ScopeConfigInterface $scopeConfig,
        AuthorizationInterface $authorization
    ) {
        $this->resource = $resource;
        $this->request = $request;
        $this->urlBuilder = $urlBuilder;
        $this->timezone = $timezone;
        $this->config = $config;
        $this->endpointUrl = $endpointUrl;
        $this->scopeConfig = $scopeConfig;
        $this->authorization = $authorization;
    }

    public function isModuleEnabled(): bool
    {
        return $this->config->isEnabled();
    }

    public function canDelete(): bool
    {
        return $this->authorization->isAllowed('Mconnect_CspReportCollector::delete');
    }

    public function getStorefrontEndpoint(): string
    {
        return (string)$this->endpointUrl->getDefaultStoreUrl();
    }

    public function getAdminEndpoint(): string
    {
        return (string)$this->endpointUrl->getAdminUrl();
    }

    /**
     * Describes where storefront and admin reports are sent today, at default scope.
     *
     * @return array<string, string>
     */
    public function getReportUriStatus(): array
    {
        $storefront = trim((string)$this->scopeConfig->getValue('csp/mode/storefront/report_uri'));
        $checkout = trim((string)$this->scopeConfig->getValue('csp/mode/storefront_checkout_index_index/report_uri'));
        $admin = trim((string)$this->scopeConfig->getValue('csp/mode/admin/report_uri'));
        return [
            'storefront' => $storefront !== ''
                ? $storefront
                : ($this->config->isReportUriStorefront() ? (string)__('this module (runtime setting)') : ''),
            'checkout' => $checkout !== '' ? $checkout : (string)__('same as storefront'),
            'admin' => $admin !== ''
                ? $admin
                : ($this->config->isReportUriAdmin() ? (string)__('this module (runtime setting)') : ''),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getFilters(): array
    {
        $area = (string)$this->request->getParam('area', '');
        return [
            'host' => mb_substr(trim((string)$this->request->getParam('host', '')), 0, 100),
            'area' => in_array($area, ['storefront', 'admin'], true) ? $area : '',
            'checkout' => (string)$this->request->getParam('checkout', '') === '1' ? '1' : '',
        ];
    }

    public function getTotal(): int
    {
        if ($this->total === null) {
            $this->total = $this->resource->countHostGroups($this->getFilters());
        }
        return $this->total;
    }

    public function getLastPage(): int
    {
        return max(1, (int)ceil($this->getTotal() / self::PAGE_SIZE));
    }

    public function getCurrentPage(): int
    {
        $page = (int)$this->request->getParam('p', 1);
        return min(max(1, $page), $this->getLastPage());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getRows(): array
    {
        return $this->resource->getHostGroups(
            $this->getFilters(),
            self::PAGE_SIZE,
            ($this->getCurrentPage() - 1) * self::PAGE_SIZE
        );
    }

    public function getPageUrl(int $page): string
    {
        $params = array_filter($this->getFilters(), static function ($value) {
            return $value !== '';
        });
        $params['p'] = $page;
        return $this->urlBuilder->getUrl('mconnect_cspreport/report/index', ['_query' => $params]);
    }

    public function getFilterAction(): string
    {
        return $this->urlBuilder->getUrl('mconnect_cspreport/report/index');
    }

    public function getViewUrl(string $host): string
    {
        return $this->urlBuilder->getUrl('mconnect_cspreport/report/view', ['_query' => ['host' => $host]]);
    }

    public function getDeleteAllUrl(): string
    {
        return $this->urlBuilder->getUrl('mconnect_cspreport/report/confirmdelete', ['_query' => ['all' => 1]]);
    }

    public function getConfigUrl(): string
    {
        return $this->urlBuilder->getUrl('adminhtml/system_config/edit', ['section' => 'mconnect_csp_report_collector']);
    }

    public function formatDate(?string $utc): string
    {
        if (!$utc) {
            return '';
        }
        try {
            return (string)$this->timezone->formatDateTime(
                new \DateTime($utc, new \DateTimeZone('UTC')),
                \IntlDateFormatter::MEDIUM,
                \IntlDateFormatter::MEDIUM
            );
        } catch (\Throwable $e) {
            return $utc . ' UTC';
        }
    }
}
