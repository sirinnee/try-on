<?php

declare(strict_types=1);

namespace Confirmi\Tests\Domain;

use Confirmi\Domain\Confirmation\ReplyClassifier;
use Confirmi\Domain\Confirmation\ReplyIntent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReplyClassifierTest extends TestCase
{
    /** @return iterable<string, array{string, ReplyIntent}> */
    public static function replies(): iterable
    {
        yield 'ey behi' => ['Ey behi', ReplyIntent::Confirmed];
        yield 'na3am arabizi' => ['na3am akid', ReplyIntent::Confirmed];
        yield 'arabic yes' => ['ايه باهي', ReplyIntent::Confirmed];
        yield 'french yes' => ['Oui, merci !', ReplyIntent::Confirmed];
        yield 'ok' => ['ok', ReplyIntent::Confirmed];
        yield 'le' => ['le', ReplyIntent::Cancelled];
        yield 'negation is not a yes' => ['ma nhebch', ReplyIntent::Cancelled];
        yield 'arabic no' => ['لا ماعادش', ReplyIntent::Cancelled];
        yield 'french cancel' => ['Annulez svp', ReplyIntent::Cancelled];
        yield 'change size' => ['nbadel el taille L', ReplyIntent::ChangeRequested];
        yield 'arabic change' => ['نبدل العنوان', ReplyIntent::ChangeRequested];
        yield 'question' => ['wa9tech tousel?', ReplyIntent::Unclear];
        yield 'empty' => ['   ', ReplyIntent::Unclear];
    }

    #[DataProvider('replies')]
    public function testItUnderstandsTheReply(string $reply, ReplyIntent $expected): void
    {
        self::assertSame($expected, (new ReplyClassifier())->classify($reply));
    }
}
