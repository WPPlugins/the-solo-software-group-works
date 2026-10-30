<?php

declare(strict_types=1);

namespace TSSG\Works\Vendor\OpenSpout\Writer\Common\Manager\Style;

use TSSG\Works\Vendor\OpenSpout\Common\Entity\Style\Style;

/**
 * @internal
 */
final readonly class PossiblyUpdatedStyle
{
    private Style $style;
    private bool $isUpdated;

    public function __construct(Style $style, bool $isUpdated)
    {
        $this->style = $style;
        $this->isUpdated = $isUpdated;
    }

    public function getStyle(): Style
    {
        return $this->style;
    }

    public function isUpdated(): bool
    {
        return $this->isUpdated;
    }
}
