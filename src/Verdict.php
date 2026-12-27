<?php

declare(strict_types=1);

namespace Sanctions;

/** What the list says about a wallet. */
enum Verdict
{
    /** The only one that allows a payment. */
    case clear;

    /** The list names it. */
    case listed;

    /** There is no list, or only an old one: nobody can be called clear. */
    case unknown;
}
