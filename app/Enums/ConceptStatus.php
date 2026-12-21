<?php

namespace App\Enums;

enum ConceptStatus: string
{
    case Rendering = 'rendering';
    case Ready = 'ready';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Failed = 'failed';
}
