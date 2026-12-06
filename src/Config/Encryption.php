<?php

declare(strict_types=1);

namespace Poczta\Config;

enum Encryption: string
{
    case Ssl = 'ssl';
    case StartTls = 'starttls';
    case None = 'none';
}
