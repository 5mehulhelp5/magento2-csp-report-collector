<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\Controller\Adminhtml\Report;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Mconnect\CspReportCollector\Model\ResourceModel\Report as ReportResource;

/**
 * POST only. Magento validates the form key for admin POST requests before execute() runs.
 */
class Delete extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Mconnect_CspReportCollector::delete';

    /** @var ReportResource */
    private $resource;

    public function __construct(Context $context, ReportResource $resource)
    {
        parent::__construct($context);
        $this->resource = $resource;
    }

    public function execute(): ResultInterface
    {
        /** @var \Magento\Backend\Model\View\Result\Redirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $redirect->setPath('*/*/index');

        if ((string)$this->getRequest()->getPost('confirm') !== '1') {
            $this->messageManager->addErrorMessage(__('Nothing was deleted. Please confirm the deletion.'));
            return $redirect;
        }

        try {
            if ((string)$this->getRequest()->getPost('all') === '1') {
                $deleted = $this->resource->deleteAll();
                $this->messageManager->addSuccessMessage(__('Deleted %1 CSP report rows.', $deleted));
                return $redirect;
            }
            $host = trim((string)$this->getRequest()->getPost('host'));
            if ($host === '') {
                $this->messageManager->addErrorMessage(__('No host given. Nothing was deleted.'));
                return $redirect;
            }
            $deleted = $this->resource->deleteHost($host);
            $this->messageManager->addSuccessMessage(__('Deleted %1 CSP report rows for %2.', $deleted, $host));
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('The reports could not be deleted: %1', $e->getMessage()));
        }
        return $redirect;
    }
}
