<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Application\UseCase\Query;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Application\UseCase\Query\AdvertisementDetailReadModel;

class AdvertisementDetailReadModelTest extends TestCase
{
    public function testSerialization(): void
    {
        $model = new AdvertisementDetailReadModel('ad', 'wiki', 'image', '/preview/image', 'https://example.com/target', 25, 10000, '2026-12-19T12:34:56+00:00', '2027-01-08T12:34:56+00:00', false, 'unpublished');
        self::assertSame([
            'advertisementIdentifier' => 'ad',
            'wikiIdentifier' => 'wiki',
            'imageIdentifier' => 'image',
            'imageUrl' => '/preview/image',
            'destinationUrl' => 'https://example.com/target',
            'cpc' => 25,
            'budget' => 10000,
            'startsAt' => '2026-12-19T12:34:56+00:00',
            'endsAt' => '2027-01-08T12:34:56+00:00',
            'autoRenew' => false,
            'status' => 'unpublished',
        ], $model->toArray());
    }
}
