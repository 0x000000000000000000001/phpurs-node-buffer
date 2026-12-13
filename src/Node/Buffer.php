<?php

$poolSizeValue = 8192;

$packNumber = static function (string $ty, float $value): string {
    return match ($ty) {
        'UInt8' => \pack('C', (int) $value),
        'Int8' => \pack('c', (int) $value),
        'UInt16LE' => \pack('v', (int) $value),
        'UInt16BE' => \pack('n', (int) $value),
        'Int16LE' => \pack('v', ((int) $value) & 0xffff),
        'Int16BE' => \pack('n', ((int) $value) & 0xffff),
        'UInt32LE' => \pack('V', (int) $value),
        'UInt32BE' => \pack('N', (int) $value),
        'Int32LE' => \pack('V', ((int) $value) & 0xffffffff),
        'Int32BE' => \pack('N', ((int) $value) & 0xffffffff),
        'FloatLE' => \pack('g', $value),
        'FloatBE' => \pack('G', $value),
        'DoubleLE' => \pack('e', $value),
        'DoubleBE' => \pack('E', $value),
        default => '',
    };
};

$encodeString = static function (string $str, string $enc): string {
    return match (\strtolower($enc)) {
        'hex' => \hex2bin($str) ?: '',
        'base64' => \base64_decode($str, false) ?: '',
        'utf16le', 'ucs2', 'ucs-2' => \mb_convert_encoding($str, 'UTF-16LE', 'UTF-8'),
        'latin1', 'binary' => \mb_convert_encoding($str, 'ISO-8859-1', 'UTF-8'),
        default => $str,
    };
};

$exports = [];

$exports['allocUnsafeImpl'] = static function ($size): \Node\Buffer\Immutable\ByteBuffer {
    return \Node\Buffer\Immutable\ByteBuffer::fromRaw(\str_repeat("\0", \max(0, (int) $size)));
};

$exports['allocUnsafeSlowImpl'] = static function ($size): \Node\Buffer\Immutable\ByteBuffer {
    return \Node\Buffer\Immutable\ByteBuffer::fromRaw(\str_repeat("\0", \max(0, (int) $size)));
};

$exports['freezeImpl'] = static function ($buff): \Node\Buffer\Immutable\ByteBuffer {
    return \Node\Buffer\Immutable\ByteBuffer::fromRaw(\Node\Buffer\Immutable\ByteBuffer::coerce($buff)->rawBytes());
};

$exports['thawImpl'] = static function ($buff): \Node\Buffer\Immutable\ByteBuffer {
    return \Node\Buffer\Immutable\ByteBuffer::fromRaw(\Node\Buffer\Immutable\ByteBuffer::coerce($buff)->rawBytes());
};

$exports['writeInternal'] = static function ($ty, $value, $offset, $buff) use ($packNumber): void {
    $b = \Node\Buffer\Immutable\ByteBuffer::coerce($buff);
    $packed = $packNumber((string) $ty, (float) $value);
    $b->writeBytesAt((int) $offset, $packed);
};

$exports['writeStringInternal'] = static function ($enc, $offset, $length, $value, $buff) use (
    $encodeString,
): int {
    $b = \Node\Buffer\Immutable\ByteBuffer::coerce($buff);
    $bytes = $encodeString((string) $value, (string) $enc);
    $limit = \max(0, (int) $length);
    if (\strlen($bytes) > $limit) {
        $bytes = \substr($bytes, 0, $limit);
    }
    return $b->writeBytesAt((int) $offset, $bytes);
};

$exports['setAtOffsetImpl'] = static function ($val, $offset, $buff): void {
    $b = \Node\Buffer\Immutable\ByteBuffer::coerce($buff);
    $pos = (int) $offset;
    if ($pos >= 0 && $pos < $b->length) {
        $b->backing->bytes[$b->offset + $pos] = \chr(((int) $val) & 0xff);
    }
};

$exports['copyImpl'] = static function ($srcStart, $srcEnd, $src, $targStart, $targ): int {
    $s = \Node\Buffer\Immutable\ByteBuffer::coerce($src);
    $t = \Node\Buffer\Immutable\ByteBuffer::coerce($targ);
    $start = \max(0, (int) $srcStart);
    $end = \min($s->length, (int) $srcEnd);
    if ($end <= $start) {
        return 0;
    }
    $slice = \substr($s->rawBytes(), $start, $end - $start);
    return $t->writeBytesAt((int) $targStart, $slice);
};

$exports['fillImpl'] = static function ($octet, $start, $end, $buff): void {
    $b = \Node\Buffer\Immutable\ByteBuffer::coerce($buff);
    $s = \max(0, (int) $start);
    $e = \min($b->length, (int) $end);
    if ($e <= $s) {
        return;
    }
    $b->writeBytesAt($s, \str_repeat(\chr(((int) $octet) & 0xff), $e - $s));
};

$exports['poolSize'] = static function () use (&$poolSizeValue): int {
    return $poolSizeValue;
};

$exports['setPoolSizeImpl'] = static function ($size) use (&$poolSizeValue): void {
    $poolSizeValue = (int) $size;
};

$swapChunks = static function ($buff, int $width): \Node\Buffer\Immutable\ByteBuffer {
    $b = \Node\Buffer\Immutable\ByteBuffer::coerce($buff);
    if ($b->length % $width !== 0) {
        throw new \RangeException("Buffer size must be a multiple of " . ($width * 8) . "-bits");
    }
    $raw = $b->rawBytes();
    $out = '';
    for ($i = 0; $i < $b->length; $i += $width) {
        $out .= \strrev(\substr($raw, $i, $width));
    }
    $b->writeBytesAt(0, $out);
    return $b;
};

$exports['swap16Impl'] = static function ($buff) use ($swapChunks): \Node\Buffer\Immutable\ByteBuffer {
    return $swapChunks($buff, 2);
};

$exports['swap32Impl'] = static function ($buff) use ($swapChunks): \Node\Buffer\Immutable\ByteBuffer {
    return $swapChunks($buff, 4);
};

$exports['swap64Impl'] = static function ($buff) use ($swapChunks): \Node\Buffer\Immutable\ByteBuffer {
    return $swapChunks($buff, 8);
};

$exports['transcodeImpl'] = static function ($buff, $from, $to) use ($encodeString): \Node\Buffer\Immutable\ByteBuffer {
    $raw = \Node\Buffer\Immutable\ByteBuffer::coerce($buff)->rawBytes();
    $utf8 = match (\strtolower((string) $from)) {
        'utf16le', 'ucs2', 'ucs-2' => \mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE'),
        'latin1', 'binary' => \mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1'),
        default => $raw,
    };
    return \Node\Buffer\Immutable\ByteBuffer::fromRaw($encodeString($utf8, (string) $to));
};

return $exports;
