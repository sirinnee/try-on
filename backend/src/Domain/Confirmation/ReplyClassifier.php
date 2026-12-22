<?php

declare(strict_types=1);

namespace Confirmi\Domain\Confirmation;

use Confirmi\Domain\Text\TextNormalizer;

/**
 * Understands the customer's answer to the confirmation message:
 * "ey behi", "na3am", "ايه", "oui" → confirmed; "le", "ma nhebch", "لا" → cancelled;
 * "nbadel el taille" → change requested.
 *
 * Negations are checked first, so "ma nhebch" is never read as "nheb" (I want).
 */
final class ReplyClassifier
{
    /** Phrases are matched on normalized text (see TextNormalizer::forMatching). */
    private const CANCEL_PHRASES = [
        'ma nhebch', 'manhebch', 'ma nhebech', 'manhebech', 'ma nheb ch', 'mch lazem', 'moch lazem', 'mouch lazem',
        'ma aadech', 'maadech', 'ma 3adech', 'nbatel', 'batel', 'batelt', 'annuler', 'annule', 'annuli', 'annulit',
        'pas besoin', 'je ne veux', 'ne veux plus', 'ما نحبش', 'مانحبش', 'ماعادش', 'نبطل', 'بطلت', 'ما عادش',
    ];

    private const CANCEL_WORDS = ['le', 'la', 'lee', 'laa', 'non', 'no', 'nn', 'لا', 'لالا'];

    private const CHANGE_PHRASES = [
        'nbadel', 'nbaddel', 'badel', 'baddel', 'beddel', 'nbedel', 'changer', 'modifier', 'change', 'autre taille',
        'autre couleur', 'autre adresse', 'نبدل', 'بدل',
    ];

    private const CONFIRM_WORDS = [
        'ey', 'eyh', 'eih', 'ih', 'iyeh', 'iyh', 'ay', 'ayh', 'oui', 'ouii', 'wi', 'ok', 'okay', 'okey', 'behi', 'bahi',
        'mriguel', 'tamam', 'naam', 'akid', 'akked', 'confirmi', 'confirme', 'confirmee', 'dacord', 'daccord', 'cv', 'yes', 'yep',
        'ايه', 'ايوه', 'نعم', 'باهي', 'اوكي', 'اكيد', 'مريقل', 'تمام', 'هايل',
    ];

    public function classify(string $reply): ReplyIntent
    {
        $text = ' '.TextNormalizer::forMatching($reply).' ';
        $tokens = TextNormalizer::tokens($reply);

        if ('  ' === $text || [] === $tokens) {
            return ReplyIntent::Unclear;
        }

        foreach (self::CANCEL_PHRASES as $phrase) {
            if (str_contains($text, ' '.TextNormalizer::forMatching($phrase).' ') || str_contains($text, ' '.TextNormalizer::forMatching($phrase))) {
                return ReplyIntent::Cancelled;
            }
        }

        foreach (self::CHANGE_PHRASES as $phrase) {
            if (str_contains($text, ' '.TextNormalizer::forMatching($phrase))) {
                return ReplyIntent::ChangeRequested;
            }
        }

        $confirm = $this->containsAny($tokens, self::CONFIRM_WORDS);
        $cancel = $this->containsAny($tokens, self::CANCEL_WORDS);

        return match (true) {
            $confirm && !$cancel => ReplyIntent::Confirmed,
            $cancel && !$confirm => ReplyIntent::Cancelled,
            default => ReplyIntent::Unclear,
        };
    }

    /**
     * @param list<string> $tokens
     * @param list<string> $words
     */
    private function containsAny(array $tokens, array $words): bool
    {
        $normalizedWords = array_map(static fn (string $w): string => TextNormalizer::forMatching($w), $words);

        return [] !== array_intersect($tokens, $normalizedWords);
    }
}
