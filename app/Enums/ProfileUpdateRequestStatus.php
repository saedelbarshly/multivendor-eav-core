<?php

namespace App\Enums;

enum ProfileUpdateRequestStatus: string
{
    case PENDING = 'pending';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
}
