<?php

namespace App\Enums;

enum RentalSessionStatus: string
{
    case Active = 'active';
    case Completed = 'completed';
}