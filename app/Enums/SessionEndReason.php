<?php

namespace App\Enums;

enum SessionEndReason: string
{
    case Expired = 'expired';
    case Manual = 'manual';
}