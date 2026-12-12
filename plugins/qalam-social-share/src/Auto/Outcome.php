<?php

namespace QalamSocialShare\Auto;

/** The social post a network created: its id there and, when the network has one, its public address. */
final class Outcome
{
    public function __construct(public readonly ?string $id = null, public readonly ?string $url = null) {}
}
