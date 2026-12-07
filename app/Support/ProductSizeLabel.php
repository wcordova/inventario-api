<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Etiqueta de talla: texto corto, sin catálogo en base de datos.
 * El tipo de talle (zapatos o ropa) solo elige los presets de la UI.
 */
final class ProductSizeLabel
{
    public const TYPE_SHOES = 1;

    public const TYPE_APPAREL = 2;

    public const PATTERN = '/^(?=.*[A-Za-z0-9])[A-Za-z0-9.]{1,10}$/';

    /** @var array<string, int> */
    private const LETTER_RANK = [
        'XS' => 1,
        'S' => 2,
        'M' => 3,
        'L' => 4,
        'XL' => 5,
        'XXL' => 6,
        'XXXL' => 7,
    ];

    public static function normalize(string $label): string
    {
        $label = trim($label);
        if (!preg_match(self::PATTERN, $label)) {
            throw new InvalidArgumentException(
                "Talla inválida \"{$label}\". Usa hasta 10 caracteres: 40, 40.5, 28K, S o XL."
            );
        }

        if (preg_match('/^[A-Za-z]+$/', $label) === 1) {
            return strtoupper($label);
        }

        return $label;
    }

    public static function assertType(int $sizeType): int
    {
        if (!in_array($sizeType, [self::TYPE_SHOES, self::TYPE_APPAREL], true)) {
            throw new InvalidArgumentException('Elige el tipo de talle: zapatos o ropa.');
        }

        return $sizeType;
    }

    /**
     * @return array{0:int,1:float,2:string}
     */
    public static function sortKey(string $label): array
    {
        $upper = strtoupper($label);
        if (isset(self::LETTER_RANK[$upper])) {
            return [0, (float) self::LETTER_RANK[$upper], $upper];
        }

        if (preg_match('/(\d+(?:\.\d+)?)/', $label, $matches) === 1) {
            return [1, (float) $matches[1], $label];
        }

        return [2, 0.0, $label];
    }

    public static function variantTitle(string $parentTitle, string $sizeLabel): string
    {
        $title = $parentTitle.' — Talla '.$sizeLabel;
        if (mb_strlen($title) > 250) {
            $title = mb_substr($parentTitle, 0, 200).' — Talla '.$sizeLabel;
        }

        return $title;
    }

    public static function skuSuffix(string $sizeLabel): string
    {
        return strtoupper(str_replace(' ', '', $sizeLabel));
    }

    /**
     * @return list<array{id:int,name:string,groups:list<array{key:string,label:string,sizes:list<string>}>}>
     */
    public static function catalogs(): array
    {
        $adult = [];
        $half = [];
        $kids = [];
        $pants = [];

        for ($size = 34; $size <= 45; $size++) {
            $adult[] = (string) $size;
        }
        for ($size = 34; $size <= 44; $size++) {
            $half[] = $size.'.5';
        }
        for ($size = 28; $size <= 33; $size++) {
            $kids[] = (string) $size;
        }
        for ($size = 28; $size <= 44; $size += 2) {
            $pants[] = (string) $size;
        }

        return [
            [
                'id' => self::TYPE_SHOES,
                'name' => 'Zapatos',
                'groups' => [
                    ['key' => 'adult', 'label' => 'Adulto EU', 'sizes' => $adult],
                    ['key' => 'half', 'label' => 'Medios', 'sizes' => $half],
                    ['key' => 'kids', 'label' => 'Kids', 'sizes' => $kids],
                ],
            ],
            [
                'id' => self::TYPE_APPAREL,
                'name' => 'Ropa',
                'groups' => [
                    ['key' => 'shirt', 'label' => 'Camisa', 'sizes' => ['XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL']],
                    ['key' => 'pants', 'label' => 'Pantalón', 'sizes' => $pants],
                ],
            ],
        ];
    }
}
