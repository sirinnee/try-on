<?php

declare(strict_types=1);

namespace Confirmi\Domain\Geo;

use Confirmi\Domain\Text\TextNormalizer;

/**
 * The 24 governorates of Tunisia, with the spellings customers actually use
 * (French, Arabic script, Arabizi).
 */
enum Governorate: string
{
    case Tunis = 'Tunis';
    case Ariana = 'Ariana';
    case BenArous = 'Ben Arous';
    case Manouba = 'Manouba';
    case Nabeul = 'Nabeul';
    case Zaghouan = 'Zaghouan';
    case Bizerte = 'Bizerte';
    case Beja = 'Béja';
    case Jendouba = 'Jendouba';
    case Kef = 'Le Kef';
    case Siliana = 'Siliana';
    case Sousse = 'Sousse';
    case Monastir = 'Monastir';
    case Mahdia = 'Mahdia';
    case Sfax = 'Sfax';
    case Kairouan = 'Kairouan';
    case Kasserine = 'Kasserine';
    case SidiBouzid = 'Sidi Bouzid';
    case Gabes = 'Gabès';
    case Medenine = 'Médenine';
    case Tataouine = 'Tataouine';
    case Gafsa = 'Gafsa';
    case Tozeur = 'Tozeur';
    case Kebili = 'Kébili';

    /** @return list<string> */
    public function aliases(): array
    {
        return match ($this) {
            self::Tunis => ['tunis', 'tounes', 'tunes', 'تونس'],
            self::Ariana => ['ariana', 'aryana', 'اريانه'],
            self::BenArous => ['ben arous', 'benarous', 'bin arous', 'بن عروس'],
            self::Manouba => ['manouba', 'mannouba', 'منوبه'],
            self::Nabeul => ['nabeul', 'nabel', 'nabil', 'نابل'],
            self::Zaghouan => ['zaghouan', 'zaghwan', 'زغوان'],
            self::Bizerte => ['bizerte', 'bnzart', 'benzart', 'binzart', 'بنزرت'],
            self::Beja => ['beja', 'baja', 'باجه'],
            self::Jendouba => ['jendouba', 'jandouba', 'جندوبه'],
            self::Kef => ['le kef', 'kef', 'el kef', 'lkef', 'الكاف'],
            self::Siliana => ['siliana', 'سليانه'],
            self::Sousse => ['sousse', 'soussa', 'sousa', 'سوسه'],
            self::Monastir => ['monastir', 'mestir', 'lmestir', 'المنستير'],
            self::Mahdia => ['mahdia', 'mehdia', 'المهديه'],
            self::Sfax => ['sfax', 'sfaks', 'safaqes', 'safaqis', 'صفاقس'],
            self::Kairouan => ['kairouan', 'qairouan', 'kirwan', 'القيروان'],
            self::Kasserine => ['kasserine', 'qasrin', 'gasrin', 'القصرين'],
            self::SidiBouzid => ['sidi bouzid', 'sidi bou zid', 'سيدي بوزيد'],
            self::Gabes => ['gabes', 'qabes', 'gabis', 'قابس'],
            self::Medenine => ['medenine', 'mednine', 'madanin', 'مدنين'],
            self::Tataouine => ['tataouine', 'tatawin', 'تطاوين'],
            self::Gafsa => ['gafsa', 'qafsa', 'قفصه'],
            self::Tozeur => ['tozeur', 'touzer', 'توزر'],
            self::Kebili => ['kebili', 'qbili', 'gbili', 'قبلي'],
        };
    }

    /**
     * Finds the governorate a free-text address mentions, if any.
     * Longer aliases win, so "sidi bouzid" is not read as something shorter.
     */
    public static function findIn(string $text): ?self
    {
        $haystack = ' '.TextNormalizer::basic($text).' ';
        $best = null;
        $bestLength = 0;

        foreach (self::cases() as $governorate) {
            foreach ($governorate->aliases() as $alias) {
                $needle = ' '.TextNormalizer::basic($alias).' ';
                if (mb_strlen($needle) > $bestLength && str_contains($haystack, $needle)) {
                    $best = $governorate;
                    $bestLength = mb_strlen($needle);
                }
            }
        }

        return $best;
    }
}
