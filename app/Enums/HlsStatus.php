<?php

namespace App\Enums;

enum HlsStatus: string
{
    case None = 'none';
    case Queued = 'queued';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';
}
