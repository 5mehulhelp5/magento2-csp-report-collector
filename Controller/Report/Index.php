<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\Controller\Report;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Mconnect\CspReportCollector\Model\Collector;
use Mconnect\CspReportCollector\Model\Config;
use Mconnect\CspReportCollector\Model\RateLimiter;
use Psr\Log\LoggerInterface;

/**
 * POST /mcspreport/report/index : receives CSP violation reports from browsers.
 * Browsers send these without a form key, so CSRF validation is skipped for this action only.
 * The answer is always empty; 204 when the report was accepted or dropped by a limit.
 */
class Index implements HttpPostActionInterface, CsrfAwareActionInterface
{
    private const CONTENT_TYPES = ['application/csp-report', 'application/reports+json', 'application/json'];

    /** @var HttpRequest */
    private $request;

    /** @var ResultFactory */
    private $resultFactory;

    /** @var Config */
    private $config;

    /** @var Collector */
    private $collector;

    /** @var RateLimiter */
    private $rateLimiter;

    /** @var RemoteAddress */
    private $remoteAddress;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        HttpRequest $request,
        ResultFactory $resultFactory,
        Config $config,
        Collector $collector,
        RateLimiter $rateLimiter,
        RemoteAddress $remoteAddress,
        LoggerInterface $logger
    ) {
        $this->request = $request;
        $this->resultFactory = $resultFactory;
        $this->config = $config;
        $this->collector = $collector;
        $this->rateLimiter = $rateLimiter;
        $this->remoteAddress = $remoteAddress;
        $this->logger = $logger;
    }

    public function execute()
    {
        if (!$this->config->isEnabled()) {
            return $this->answer(404);
        }

        $contentType = strtolower(trim(explode(';', (string)$this->request->getHeader('Content-Type'))[0]));
        if (!in_array($contentType, self::CONTENT_TYPES, true)) {
            return $this->answer(415);
        }

        $maxBytes = $this->config->getMaxBodyBytes();
        $length = $this->request->getHeader('Content-Length');
        if ($length !== false && (int)$length > $maxBytes) {
            return $this->answer(413);
        }

        $ip = (string)$this->remoteAddress->getRemoteAddress();
        if (!$this->rateLimiter->allow($ip !== '' ? $ip : 'unknown', $this->config->getRateLimit())) {
            return $this->answer(204);
        }

        $body = (string)$this->request->getContent();
        if ($body === '') {
            return $this->answer(204);
        }
        if (strlen($body) > $maxBytes) {
            return $this->answer(413);
        }

        try {
            $area = (string)$this->request->getParam('area') === Collector::AREA_ADMIN
                ? Collector::AREA_ADMIN
                : Collector::AREA_STOREFRONT;
            $this->collector->collect($body, $area);
        } catch (\Throwable $e) {
            $this->logger->error('CSP report could not be stored: ' . $e->getMessage());
        }
        return $this->answer(204);
    }

    /**
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }

    private function answer(int $code): Raw
    {
        /** @var Raw $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_RAW);
        $result->setHttpResponseCode($code);
        $result->setHeader('Cache-Control', 'no-store', true);
        $result->setContents('');
        return $result;
    }
}
