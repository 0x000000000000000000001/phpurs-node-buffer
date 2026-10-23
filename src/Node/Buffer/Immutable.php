<?php

// Immutable buffers are represented as PHP byte strings.
$exports = [];

$exports['showImpl'] = function ($buff) {
    return '<Buffer ' . bin2hex($buff) . '>';
};

$exports['eqImpl'] = function ($a, $b) {
    return $a === $b;
};

$exports['compareImpl'] = function ($a, $b) {
    return strcmp($a, $b);
};

$exports['comparePartsImpl'] = function (
    $src,
    $target,
    $targetStart,
    $targetEnd,
    $sourceStart,
    $sourceEnd,
) {
    $source = substr($src, $sourceStart, $sourceEnd - $sourceStart);
    $part = substr($target, $targetStart, $targetEnd - $targetStart);
    return strcmp($source, $part);
};

$exports['alloc'] = function ($size) {
    return str_repeat("\0", (int) $size);
};

$exports['fromArray'] = function ($octets) {
    $out = '';
    foreach ($octets as $octet) {
        $out .= chr($octet & 0xff);
    }
    return $out;
};

$exports['toArray'] = function ($buff) {
    return array_values(unpack('C*', $buff === '' ? "\0" : $buff)) === []
        ? []
        : array_values(unpack('C*', $buff));
};

$exports['toArrayBuffer'] = function ($buff) {
    return $buff;
};

$exports['fromArrayBuffer'] = function ($ab) {
    return $ab;
};

$exports['fromStringImpl'] = function ($str, $encoding) {
    return $str;
};

$exports['readImpl'] = function ($ty, $offset, $buff) {
    $sub = substr($buff, (int) $offset);
    switch ($ty) {
        case 'UInt8':
            return unpack('C', $sub)[1];
        case 'Int8':
            return unpack('c', $sub)[1];
        case 'UInt16LE':
            return unpack('v', $sub)[1];
        case 'UInt16BE':
            return unpack('n', $sub)[1];
        case 'UInt32LE':
            return unpack('V', $sub)[1];
        case 'UInt32BE':
            return unpack('N', $sub)[1];
        case 'FloatLE':
            return unpack('g', $sub)[1];
        case 'FloatBE':
            return unpack('G', $sub)[1];
        case 'DoubleLE':
            return unpack('e', $sub)[1];
        case 'DoubleBE':
            return unpack('E', $sub)[1];
        default:
            return 0;
    }
};

$exports['readStringImpl'] = function ($enc, $start, $end, $buff) {
    return substr($buff, (int) $start, (int) $end - (int) $start);
};

$exports['toStringImpl'] = function ($enc, $buff) {
    return $buff;
};

$exports['toStringSubImpl'] = function ($enc, $start, $end, $buff) {
    return substr($buff, (int) $start, (int) $end - (int) $start);
};

$exports['getAtOffsetImpl'] = function ($offset, $buff) {
    $offset = (int) $offset;
    if ($offset < 0 || $offset >= strlen($buff)) {
        return null;
    }
    return ord($buff[$offset]);
};

$exports['sliceImpl'] = function ($start, $end, $buff) {
    return substr($buff, (int) $start, (int) $end - (int) $start);
};

$exports['concat'] = function ($buffs) {
    return implode('', $buffs);
};

$exports['concatToLength'] = function ($buffs, $totalLength) {
    return substr(implode('', $buffs), 0, (int) $totalLength);
};

$exports['size'] = function ($buff) {
    return strlen($buff);
};

return $exports;
