<?php

declare(strict_types=1);

namespace TSSG\Works\Vendor\OpenSpout\Writer\XLSX;

use TSSG\Works\Vendor\OpenSpout\Common\Helper\Escaper\XLSX;
use TSSG\Works\Vendor\OpenSpout\Common\Helper\StringHelper;
use TSSG\Works\Vendor\OpenSpout\Writer\AbstractWriterMultiSheets;
use TSSG\Works\Vendor\OpenSpout\Writer\Common\Entity\Workbook;
use TSSG\Works\Vendor\OpenSpout\Writer\Common\Helper\ZipHelper;
use TSSG\Works\Vendor\OpenSpout\Writer\XLSX\Helper\FileSystemHelper;
use TSSG\Works\Vendor\OpenSpout\Writer\XLSX\Manager\CommentsManager;
use TSSG\Works\Vendor\OpenSpout\Writer\XLSX\Manager\SharedStringsManager;
use TSSG\Works\Vendor\OpenSpout\Writer\XLSX\Manager\Style\StyleManager;
use TSSG\Works\Vendor\OpenSpout\Writer\XLSX\Manager\Style\StyleRegistry;
use TSSG\Works\Vendor\OpenSpout\Writer\XLSX\Manager\WorkbookManager;
use TSSG\Works\Vendor\OpenSpout\Writer\XLSX\Manager\WorksheetManager;
use RuntimeException;

final class Writer extends AbstractWriterMultiSheets
{
    /** @var string Content-Type value for the header */
    protected static string $headerContentType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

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
        throw new RuntimeException('Method unsopported for XLSX documents: use the Options properties instead.');
    }

    protected function createWorkbookManager(): WorkbookManager
    {
        $workbook = new Workbook();

        $fileSystemHelper = new FileSystemHelper(
            $this->options->tempFolder,
            new ZipHelper(),
            new XLSX(),
            $this->options->properties,
        );
        $fileSystemHelper->createBaseFilesAndFolders();

        $xlFolder = $fileSystemHelper->getXlFolder();
        $sharedStringsManager = new SharedStringsManager($xlFolder, new XLSX());

        $escaper = new XLSX();

        $styleManager = new StyleManager(
            new StyleRegistry($this->options->FALLBACK_STYLE),
            $escaper
        );

        $commentsManager = new CommentsManager($xlFolder, new XLSX());

        $worksheetManager = new WorksheetManager(
            $this->options,
            $styleManager,
            $commentsManager,
            $sharedStringsManager,
            $escaper,
            StringHelper::factory()
        );

        return new WorkbookManager(
            $workbook,
            $this->options,
            $worksheetManager,
            $styleManager,
            $fileSystemHelper
        );
    }
}
