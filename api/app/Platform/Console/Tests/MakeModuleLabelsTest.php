<?php

namespace App\Platform\Console\Tests;

use App\Platform\Console\MakeModuleCommand;
use PHPUnit\Framework\TestCase;

/** A module's record words: the head noun made singular or plural, in sentence case (found rebuilding the V1 demo). */
class MakeModuleLabelsTest extends TestCase
{
    public function test_a_name_is_worded_by_its_head_noun(): void
    {
        $this->assertSame(['Unit of measure', 'Units of measure'], MakeModuleCommand::labels('UnitsOfMeasure'));
        $this->assertSame(['Tax rate', 'Tax rates'], MakeModuleCommand::labels('TaxRates'));
        $this->assertSame(['Task', 'Tasks'], MakeModuleCommand::labels('Tasks'));
        $this->assertSame(['Item image', 'Item images'], MakeModuleCommand::labels('ItemImages', 'Item image'));
        $this->assertSame(['Bill of lading', 'Bills of lading'], MakeModuleCommand::labels('BillsOfLading', 'Bill of lading'));
    }
}
