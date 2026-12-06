<?php

namespace SextaNet\TransbankSandbox;

enum Outcome: string
{
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
}
