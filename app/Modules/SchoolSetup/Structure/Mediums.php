<?php

namespace App\Modules\SchoolSetup\Structure;

/**
 * The languages a section may be taught in (decision 85): English and the scheduled
 * languages schools most often teach in. Codes are ISO 639-1; labels are in the web app.
 * A new one needs a migration, as the database checks the list.
 */
final class Mediums
{
    public const CODES = ['en', 'ta', 'hi', 'te', 'kn', 'ml', 'mr', 'bn', 'gu', 'pa', 'or', 'ur'];
}
