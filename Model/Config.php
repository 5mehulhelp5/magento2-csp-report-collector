<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * All settings are global (default scope).
 */
class Config
{
    private const PREFIX = 'mconnect_csp_report_collector/';
    private const XML_PATH_GENERAL_EMAIL = 'trans_email/ident_general/email';

    /** @var ScopeConfigInterface */
    private $scopeConfig;

    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    public function isEnabled(): bool
    {
        return $this->flag('general/enabled');
    }

    public function isReportUriStorefront(): bool
    {
        return $this->isEnabled() && $this->flag('report_uri/storefront');
    }

    public function isReportUriAdmin(): bool
    {
        return $this->isEnabled() && $this->flag('report_uri/admin');
    }

    public function getMaxBodyBytes(): int
    {
        return $this->positiveInt('collect/max_body_kb', 64) * 1024;
    }

    /** 0 means no limit. */
    public function getRateLimit(): int
    {
        $value = $this->value('collect/rate_limit');
        if ($value === null || $value === '') {
            return 60;
        }
        return max(0, (int)$value);
    }

    public function getMaxRows(): int
    {
        return $this->positiveInt('collect/max_rows', 20000);
    }

    public function isOwnDomainsOnly(): bool
    {
        return $this->flag('collect/own_domains_only');
    }

    public function isIgnoreExtensions(): bool
    {
        return $this->flag('collect/ignore_extensions');
    }

    public function isAlertEnabled(): bool
    {
        return $this->isEnabled() && $this->flag('alert/enabled');
    }

    /**
     * @return string[] lower case path fragments
     */
    public function getCheckoutPaths(): array
    {
        $result = [];
        foreach (explode(',', (string)$this->value('alert/checkout_paths')) as $path) {
            $path = strtolower(trim($path));
            if ($path !== '') {
                $result[] = $path;
            }
        }
        return array_values(array_unique($result));
    }

    public function getRetentionDays(): int
    {
        return $this->positiveInt('log/retention_days', 30);
    }

    public function getSenderIdentity(): string
    {
        $value = trim((string)$this->value('alert/sender'));
        return $value !== '' ? $value : 'general';
    }

    /**
     * @return string[]
     */
    public function getRecipients(): array
    {
        $result = [];
        foreach (explode(',', (string)$this->value('alert/recipients')) as $email) {
            $email = trim($email);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $result[] = $email;
            }
        }
        if (!$result) {
            $fallback = trim((string)$this->scopeConfig->getValue(self::XML_PATH_GENERAL_EMAIL));
            if ($fallback !== '' && filter_var($fallback, FILTER_VALIDATE_EMAIL)) {
                $result[] = $fallback;
            }
        }
        return array_values(array_unique($result));
    }

    /**
     * @return mixed
     */
    private function value(string $path)
    {
        return $this->scopeConfig->getValue(self::PREFIX . $path);
    }

    private function flag(string $path): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . $path);
    }

    private function positiveInt(string $path, int $default): int
    {
        $value = (int)$this->value($path);
        return $value > 0 ? $value : $default;
    }
}
