<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\Model;

use Magento\Framework\UrlInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Builds the absolute URL of the report endpoint. Admin reports go to the default store view
 * with "area/admin" in the path so they are stored as admin rows.
 */
class EndpointUrl
{
    public const ROUTE_PATH = 'mcspreport/report/index/';

    /** @var StoreManagerInterface */
    private $storeManager;

    public function __construct(StoreManagerInterface $storeManager)
    {
        $this->storeManager = $storeManager;
    }

    public function getStorefrontUrl(): ?string
    {
        return $this->build($this->storeManager->getStore(), '');
    }

    public function getDefaultStoreUrl(): ?string
    {
        return $this->build($this->storeManager->getDefaultStoreView(), '');
    }

    public function getAdminUrl(): ?string
    {
        return $this->build($this->storeManager->getDefaultStoreView(), 'area/admin/');
    }

    /**
     * @param StoreInterface|null $store
     */
    private function build($store, string $suffix): ?string
    {
        if (!$store instanceof Store || !$store->getId()) {
            return null;
        }
        $base = (string)$store->getBaseUrl(UrlInterface::URL_TYPE_LINK);
        if ($base === '') {
            return null;
        }
        return rtrim($base, '/') . '/' . self::ROUTE_PATH . $suffix;
    }
}
