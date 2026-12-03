<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\Controller\Adminhtml\Report;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;

/**
 * Confirm step before deleting reports. Shows what will be removed and a POST form with the form key.
 */
class ConfirmDelete extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Mconnect_CspReportCollector::delete';

    public function execute(): ResultInterface
    {
        /** @var \Magento\Backend\Model\View\Result\Page $resultPage */
        $resultPage = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $resultPage->setActiveMenu('Mconnect_CspReportCollector::reports');
        $resultPage->getConfig()->getTitle()->prepend(__('Delete CSP Reports'));
        return $resultPage;
    }
}
