<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Application\UseCase\Query\AdvertisementReadModel;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsOutput;

class ListAdvertisementsOutputTest extends TestCase
{
    public function testReturnsOnlyAdvertisementsAndNextCursor(): void
    {
        $advertisement = new AdvertisementReadModel('ad', 'wiki', 'Selected Wiki', 'image', '/preview/image', 'mobile-image', '/preview/mobile-image', 25, 10000, '2026-12-19T12:34:56+00:00', '2027-01-08T12:34:56+00:00', 'unpublished');
        $output = new ListAdvertisementsOutput();
        $output->output([$advertisement], 'next-cursor');
        self::assertSame(['advertisements' => [$advertisement->toArray()], 'nextCursor' => 'next-cursor'], $output->toArray());
    }

    public function testEmptyPageHasNoNextCursor(): void
    {
        $output = new ListAdvertisementsOutput();
        $output->output([], null);
        self::assertSame(['advertisements' => [], 'nextCursor' => null], $output->toArray());
    }
}
