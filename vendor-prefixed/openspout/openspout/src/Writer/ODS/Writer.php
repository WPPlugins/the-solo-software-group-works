<?php

declare(strict_types=1);

namespace TSSG\Works\Vendor\OpenSpout\Writer\ODS;

use TSSG\Works\Vendor\OpenSpout\Common\Helper\Escaper\ODS;
use TSSG\Works\Vendor\OpenSpout\Writer\AbstractWriterMultiSheets;
use TSSG\Works\Vendor\OpenSpout\Writer\Common\Entity\Workbook;
use TSSG\Works\Vendor\OpenSpout\Writer\Common\Helper\ZipHelper;
use TSSG\Works\Vendor\OpenSpout\Writer\ODS\Helper\FileSystemHelper;
use TSSG\Works\Vendor\OpenSpout\Writer\ODS\Manager\Style\StyleManager;
use TSSG\Works\Vendor\OpenSpout\Writer\ODS\Manager\Style\StyleRegistry;
use TSSG\Works\Vendor\OpenSpout\Writer\ODS\Manager\WorkbookManager;
use TSSG\Works\Vendor\OpenSpout\Writer\ODS\Manager\WorksheetManager;

final class Writer extends AbstractWriterMultiSheets
{
    /** @var string Content-Type value for the header */
    protected static string $headerContentType = 'application/vnd.oasis.opendocument.spreadsheet';
    protected string $creator = 'TSSG\Works\Vendor\OpenSpout';
    private readonly Options $options;

    public function __construct(?Options $options = null)
    {
        $this->options = $options ?? new Options();
    }

    public function getOptions(): Options
    {
        return $this->options;
    }

    public function setCreator(string $creator): void
    {
        $this->creator = $creator;
    }

    protected function createWorkbookManager(): WorkbookManager
    {
        $workbook = new Workbook();

        $fileSystemHelper = new FileSystemHelper($this->options->tempFolder, new ZipHelper(), $this->creator);
        $fileSystemHelper->createBaseFilesAndFolders();

        $styleManager = new StyleManager(new StyleRegistry($this->options->FALLBACK_STYLE), $this->options);
        $worksheetManager = new WorksheetManager($styleManager, new ODS());

        return new WorkbookManager(
            $workbook,
            $this->options,
            $worksheetManager,
            $styleManager,
            $fileSystemHelper
        );
    }
}
