<?php

namespace Tests\Unit;

use App\Services\PricingService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PricingServiceTest extends TestCase
{
    private PricingService $pricing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pricing = new PricingService;
    }

    /**
     * @return array<string, array{int, float, float, bool, array{line_sub_total: float, tax_amount: float, line_total_amount: float}}>
     */
    public static function lineCases(): array
    {
        return [
            'exclusive 5%' => [10, 50.0, 5.0, false, ['line_sub_total' => 500.0, 'tax_amount' => 25.0, 'line_total_amount' => 525.0]],
            'exclusive 12% rounds tax' => [3, 33.33, 12.0, false, ['line_sub_total' => 99.99, 'tax_amount' => 12.0, 'line_total_amount' => 111.99]],
            'inclusive 12% extracts tax' => [1, 112.0, 12.0, true, ['line_sub_total' => 100.0, 'tax_amount' => 12.0, 'line_total_amount' => 112.0]],
            'inclusive 18% keeps gross total' => [2, 59.0, 18.0, true, ['line_sub_total' => 100.0, 'tax_amount' => 18.0, 'line_total_amount' => 118.0]],
            'zero rate exclusive' => [4, 25.0, 0.0, false, ['line_sub_total' => 100.0, 'tax_amount' => 0.0, 'line_total_amount' => 100.0]],
            'zero rate inclusive' => [4, 25.0, 0.0, true, ['line_sub_total' => 100.0, 'tax_amount' => 0.0, 'line_total_amount' => 100.0]],
            'zero quantity' => [0, 99.0, 12.0, false, ['line_sub_total' => 0.0, 'tax_amount' => 0.0, 'line_total_amount' => 0.0]],
        ];
    }

    /**
     * @param  array{line_sub_total: float, tax_amount: float, line_total_amount: float}  $expected
     */
    #[DataProvider('lineCases')]
    public function test_line_with_tax_rate(int $quantity, float $unitPrice, float $rate, bool $inclusive, array $expected): void
    {
        $line = $this->pricing->lineWithTaxRate($quantity, $unitPrice, $rate, $inclusive);

        $this->assertEqualsWithDelta($expected['line_sub_total'], $line['line_sub_total'], 0.001);
        $this->assertEqualsWithDelta($expected['tax_amount'], $line['tax_amount'], 0.001);
        $this->assertEqualsWithDelta($expected['line_total_amount'], $line['line_total_amount'], 0.001);
    }

    public function test_inclusive_line_parts_add_up_to_total(): void
    {
        $line = $this->pricing->lineWithTaxRate(7, 13.99, 5.0, true);

        $this->assertEqualsWithDelta($line['line_total_amount'], $line['line_sub_total'] + $line['tax_amount'], 0.011);
    }

    public function test_total_from_items_sums_in_paise_without_float_drift(): void
    {
        $items = array_fill(0, 10, ['line_total_amount' => 0.1]);

        $this->assertSame(1.0, $this->pricing->totalFromItems($items));
    }

    public function test_total_from_items_ignores_items_without_line_total(): void
    {
        $this->assertSame(10.5, $this->pricing->totalFromItems([
            ['line_total_amount' => 10.5],
            ['quantity' => 3],
        ]));
    }

    public function test_purchase_price_from_mrp_applies_discount(): void
    {
        $this->assertSame(80.0, $this->pricing->purchasePriceFromMrp(100, 20));
        $this->assertSame(66.67, $this->pricing->purchasePriceFromMrp(83.33, 19.99));
        $this->assertSame(100.0, $this->pricing->purchasePriceFromMrp(100, 0));
    }

    public function test_money_rounds_to_two_decimals(): void
    {
        $this->assertSame(10.01, $this->pricing->money(10.005));
        $this->assertSame(10.0, $this->pricing->money(10.004));
    }
}
