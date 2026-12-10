<?php

namespace App\Modules\Storage\Enums;

enum ChunkState: string
{
    case Pending = 'pending';
    case Stored = 'stored';
    case Replicated = 'replicated';
    case Unreferenced = 'unreferenced';
    case Deleting = 'deleting';
    case Deleted = 'deleted';
}
