<?php

namespace App\Modules\Students\Enums;

/** As UDISE+ records a student: boy, girl or transgender (decision 90). */
enum Gender: string
{
    case Male = 'male';
    case Female = 'female';
    case Transgender = 'transgender';
}
