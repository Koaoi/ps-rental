<?php

namespace App\Enums;

enum RentalTransactionType: string
{
    case New = 'new';
    case Extension = 'extension';
}