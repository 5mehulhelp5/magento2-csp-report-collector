<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Host names of every store view base URL plus the custom admin URL, if one is set.
 */
class StoreDomains
{
    /** @var StoreManagerInterface */
    private $storeManager;

    /** @var ScopeConfigInterface */
    private $scopeConfig;

    /** @var string[]|null */
    private $hosts;

    public function __construct(StoreManagerInterface $storeManager, ScopeConfigInterface $scopeConfig)
    {
        $this->storeManager = $storeManager;
        $this->scopeConfig = $scopeConfig;
    }

    public function isOwnHost(string $host): bool
    {
        return in_array(strtolower($host), $this->getHosts(), true);
    }

    /**
     * @return string[]
     */
    public function getHosts(): array
    {
        if ($this->hosts !== null) {
            return $this->hosts;
        }
        $hosts = [];
        foreach ($this->storeManager->getStores(true) as $store) {
            foreach ([false, true] as $secure) {
                $host = parse_url((string)$store->getBaseUrl(UrlInterface::URL_TYPE_WEB, $secure), PHP_URL_HOST);
                if (is_string($host) && $host !== '') {
                    $hosts[] = strtolower($host);
                }
            }
        }
        if ($this->scopeConfig->isSetFlag('admin/url/use_custom')) {
            $host = parse_url((string)$this->scopeConfig->getValue('admin/url/custom'), PHP_URL_HOST);
            if (is_string($host) && $host !== '') {
                $hosts[] = strtolower($host);
            }
        }
        $this->hosts = array_values(array_unique($hosts));
        return $this->hosts;
    }
}
