<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\ViewModel;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Mconnect\CspReportCollector\Model\ResourceModel\Report as ReportResource;
use Mconnect\CspReportCollector\Model\WhitelistSnippet;

/**
 * Details page of one blocked host, and the delete confirm page.
 */
class HostDetail implements ArgumentInterface
{
    public const MAX_ROWS = 500;

    /** @var ReportResource */
    private $resource;

    /** @var RequestInterface */
    private $request;

    /** @var UrlInterface */
    private $urlBuilder;

    /** @var TimezoneInterface */
    private $timezone;

    /** @var WhitelistSnippet */
    private $snippet;

    /** @var AuthorizationInterface */
    private $authorization;

    public function __construct(
        ReportResource $resource,
        RequestInterface $request,
        UrlInterface $urlBuilder,
        TimezoneInterface $timezone,
        WhitelistSnippet $snippet,
        AuthorizationInterface $authorization
    ) {
        $this->resource = $resource;
        $this->request = $request;
        $this->urlBuilder = $urlBuilder;
        $this->timezone = $timezone;
        $this->snippet = $snippet;
        $this->authorization = $authorization;
    }

    public function getHost(): string
    {
        return mb_substr(trim((string)$this->request->getParam('host', '')), 0, 255);
    }

    public function isDeleteAll(): bool
    {
        return (string)$this->request->getParam('all', '') === '1';
    }

    public function canDelete(): bool
    {
        return $this->authorization->isAllowed('Mconnect_CspReportCollector::delete');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getRows(): array
    {
        $host = $this->getHost();
        return $host === '' ? [] : $this->resource->getRowsForHost($host, self::MAX_ROWS);
    }

    public function countRows(): int
    {
        $host = $this->getHost();
        return $host === '' ? 0 : $this->resource->countRowsForHost($host);
    }

    public function countAll(): int
    {
        return $this->resource->countAll();
    }

    public function isKeyword(): bool
    {
        return $this->snippet->isKeyword($this->getHost());
    }

    public function getSnippet(): string
    {
        $host = $this->getHost();
        if ($host === '') {
            return '';
        }
        return $this->snippet->build($host, $this->resource->getDirectivesForHost($host));
    }

    /**
     * Directives reported for this host that a csp_whitelist.xml entry cannot cover.
     *
     * @return string[]
     */
    public function getUnmappedDirectives(): array
    {
        $result = [];
        foreach ($this->resource->getDirectivesForHost($this->getHost()) as $directive) {
            if ($this->snippet->mapDirective((string)$directive) === null) {
                $result[] = (string)$directive;
            }
        }
        return $result;
    }

    public function getBackUrl(): string
    {
        return $this->urlBuilder->getUrl('mconnect_cspreport/report/index');
    }

    public function getConfirmDeleteUrl(): string
    {
        return $this->urlBuilder->getUrl('mconnect_cspreport/report/confirmdelete', ['_query' => ['host' => $this->getHost()]]);
    }

    public function getDeleteActionUrl(): string
    {
        return $this->urlBuilder->getUrl('mconnect_cspreport/report/delete');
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
