<?php

declare(strict_types=1);

namespace TSSG\Works\Vendor\OpenSpout\Reader;

use Iterator;
use TSSG\Works\Vendor\OpenSpout\Common\Entity\Row;

/**
 * @extends Iterator<Row>
 */
interface RowIteratorInterface extends Iterator
{
    public function current(): ?Row;
}
