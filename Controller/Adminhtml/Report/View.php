<?php
declare(strict_types=1);

namespace Mconnect\CspReportCollector\Controller\Adminhtml\Report;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;

class View extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Mconnect_CspReportCollector::reports';

    public function execute(): ResultInterface
    {
        $host = trim((string)$this->getRequest()->getParam('host'));
        if ($host === '') {
            /** @var \Magento\Backend\Model\View\Result\Redirect $redirect */
            $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
            return $redirect->setPath('*/*/index');
        }
        /** @var \Magento\Backend\Model\View\Result\Page $resultPage */
        $resultPage = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $resultPage->setActiveMenu('Mconnect_CspReportCollector::reports');
        $resultPage->getConfig()->getTitle()->prepend(__('CSP Reports: %1', $host));
        return $resultPage;
    }
}
