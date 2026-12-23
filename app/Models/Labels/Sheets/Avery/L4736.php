<?php

namespace App\Models\Labels\Sheets\Avery;

use App\Helpers\Helper;
use App\Models\Labels\RectangleSheet;

abstract class L4736 extends RectangleSheet
{
    private const PAPER_FORMAT = 'A4';

    private const PAPER_ORIENTATION = 'P';

    /* Data in pt from Word Template */
    private const COLUMN1_X = 31.70;

    private const COLUMN2_X = 167.92;

    private const ROW1_Y = 53.00;

    private const ROW2_Y = 112.8;

    private const LABEL_W = 122.24;

    private const LABEL_H = 66.5;

    private readonly float $pageWidth;

    private readonly float $pageHeight;

    private readonly float $pageMarginLeft;

    private readonly float $pageMarginTop;

    private readonly float $columnSpacing;

    private readonly float $rowSpacing;

    private readonly float $labelWidth;

    private readonly float $labelHeight;

    public function __construct()
    {
        $paperSize = static::fromFormat(self::PAPER_FORMAT, self::PAPER_ORIENTATION, $this->getUnit(), 0);
        $this->pageWidth = $paperSize->width;
        $this->pageHeight = $paperSize->height;

        $this->pageMarginLeft = Helper::convertUnit(self::COLUMN1_X, 'pt', $this->getUnit());
        $this->pageMarginTop = Helper::convertUnit(self::ROW1_Y, 'pt', $this->getUnit());

        $columnSpacingPt = self::COLUMN2_X - self::COLUMN1_X - self::LABEL_W;
        $this->columnSpacing = Helper::convertUnit($columnSpacingPt, 'pt', $this->getUnit());
        $rowSpacingPt = self::ROW2_Y - self::ROW1_Y - self::LABEL_H;
        $this->rowSpacing = Helper::convertUnit($rowSpacingPt, 'pt', $this->getUnit());

        $this->labelWidth = Helper::convertUnit(self::LABEL_W, 'pt', $this->getUnit());
        $this->labelHeight = Helper::convertUnit(self::LABEL_H, 'pt', $this->getUnit());
    }

    public function getPageWidth()
    {
        return $this->pageWidth;
    }

    public function getPageHeight()
    {
        return $this->pageHeight;
    }

    public function getPageMarginTop()
    {
        return $this->pageMarginTop;
    }

    public function getPageMarginBottom()
    {
        return $this->pageMarginTop;
    }

    public function getPageMarginLeft()
    {
        return $this->pageMarginLeft;
    }

    public function getPageMarginRight()
    {
        return $this->pageMarginLeft;
    }

    public function getColumns()
    {
        return 4;
    }

    public function getRows()
    {
        return 12;
    }

    public function getLabelColumnSpacing()
    {
        return $this->columnSpacing;
    }

    public function getLabelRowSpacing()
    {
        return $this->rowSpacing;
    }

    public function getLabelWidth()
    {
        return $this->labelWidth;
    }

    public function getLabelHeight()
    {
        return $this->labelHeight;
    }

    public function getLabelBorder()
    {
        return 0;
    }
}
