<?php

namespace Tests\Unit;

use App\Support\ProductSizeLabel;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ProductSizeLabelTest extends TestCase
{
    public function test_accepts_integer_half_and_short_suffix(): void
    {
        $this->assertSame('40', ProductSizeLabel::normalize(' 40 '));
        $this->assertSame('40.5', ProductSizeLabel::normalize('40.5'));
        $this->assertSame('28K', ProductSizeLabel::normalize('28K'));
        $this->assertSame('XL', ProductSizeLabel::normalize('xl'));
    }

    public function test_rejects_empty_or_too_long_labels(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ProductSizeLabel::normalize('talla-larga');
    }

    public function test_sorts_numeric_labels_before_text(): void
    {
        $labels = ['XL', '10', 'S', '9', '40.5', 'M'];
        usort($labels, fn (string $left, string $right) => ProductSizeLabel::sortKey($left) <=> ProductSizeLabel::sortKey($right));

        $this->assertSame(['S', 'M', 'XL', '9', '10', '40.5'], $labels);
    }

    public function test_catalogs_split_shoes_and_apparel(): void
    {
        $catalogs = ProductSizeLabel::catalogs();

        $this->assertSame(ProductSizeLabel::TYPE_SHOES, $catalogs[0]['id']);
        $this->assertSame('Zapatos', $catalogs[0]['name']);
        $this->assertContains('40.5', $catalogs[0]['groups'][1]['sizes']);
        $this->assertSame(ProductSizeLabel::TYPE_APPAREL, $catalogs[1]['id']);
        $this->assertSame(['XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL'], $catalogs[1]['groups'][0]['sizes']);
        $this->assertContains('32', $catalogs[1]['groups'][1]['sizes']);
    }
}
