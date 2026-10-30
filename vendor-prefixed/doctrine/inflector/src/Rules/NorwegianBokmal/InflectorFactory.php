<?php

declare(strict_types=1);

namespace TSSG\Works\Vendor\Doctrine\Inflector\Rules\NorwegianBokmal;

use TSSG\Works\Vendor\Doctrine\Inflector\GenericLanguageInflectorFactory;
use TSSG\Works\Vendor\Doctrine\Inflector\Rules\Ruleset;

final class InflectorFactory extends GenericLanguageInflectorFactory
{
    protected function getSingularRuleset(): Ruleset
    {
        return Rules::getSingularRuleset();
    }

    protected function getPluralRuleset(): Ruleset
    {
        return Rules::getPluralRuleset();
    }
}
