<?php

declare(strict_types=1);

namespace Confirmi\Domain\Confirmation;

enum MessageLanguage: string
{
    /** Tunisian Darija written in Latin letters, the way most customers text. */
    case DarijaLatin = 'darija_latin';
    /** Tunisian Darija in Arabic script. */
    case DarijaArabic = 'darija_arabic';
    case French = 'fr';
}
