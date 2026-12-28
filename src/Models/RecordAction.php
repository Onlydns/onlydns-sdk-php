<?php

declare(strict_types=1);

namespace OnlyDNS\Models;

/**
 * What a DNSRecordChange does.
 */
enum RecordAction: string
{
    case CREATE = 'create';
    case MODIFY = 'modify';
    case DELETE = 'delete';
}
