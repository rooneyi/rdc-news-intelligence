<?php

declare(strict_types=1);

namespace App\Domain\Check;

enum Channel: string
{
    case Web = 'web';
    case Mobile = 'mobile';
    case Admin = 'admin';
    case Whatsapp = 'whatsapp';
    case Telegram = 'telegram';
}
