<?php

declare(strict_types=1);

namespace TSSG\Works\Vendor\OpenSpout\Writer\Common\Manager\Style;

use TSSG\Works\Vendor\OpenSpout\Common\Entity\Style\Style;

/**
 * @internal
 */
interface StyleManagerInterface
{
    /**
     * Registers the given style as a used style.
     * Duplicate styles won't be registered more than once.
     *
     * @param Style $style The style to be registered
     *
     * @return non-negative-int
     */
    public function registerStyle(Style $style): int;
}
