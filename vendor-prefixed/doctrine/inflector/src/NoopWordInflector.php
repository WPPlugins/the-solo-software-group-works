<?php

declare(strict_types=1);

namespace TSSG\Works\Vendor\Doctrine\Inflector;

class NoopWordInflector implements WordInflector
{
    public function inflect(string $word): string
    {
        return $word;
    }
}
