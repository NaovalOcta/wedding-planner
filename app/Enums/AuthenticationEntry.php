<?php

namespace App\Enums;

enum AuthenticationEntry: string
{
    case Owner = 'owner';
    case Member = 'member';
}
