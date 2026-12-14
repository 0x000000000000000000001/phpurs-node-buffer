<?php
declare(strict_types=1);

namespace Node\Encoding;

function byteLengthImpl(string $str, string $enc): int
{
    return \strlen($str);
}
