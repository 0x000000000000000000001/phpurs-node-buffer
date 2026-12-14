<?php
declare(strict_types=1);

namespace Node\Buffer;

function byteBufferClass(): string
{
    if (\class_exists('\Node\Buffer\Immutable\Ffi\ByteBuffer', false)) {
        return '\Node\Buffer\Immutable\Ffi\ByteBuffer';
    }
    if (\class_exists('\Node\Buffer\Immutable\ByteBuffer', false)) {
        return '\Node\Buffer\Immutable\ByteBuffer';
    }
    throw new \RuntimeException('Node.Buffer.Immutable ByteBuffer class is not loaded.');
}

function newByteBuffer(string $bytes): object
{
    $class = byteBufferClass();
    return $class::fromRaw($bytes);
}

function coerceByteBuffer(mixed $buff): object
{
    $class = byteBufferClass();
    return $class::coerce($buff);
}

function poolSizeState(?int $next = null): int
{
    static $poolSize = 8192;
    if ($next !== null) {
        $poolSize = $next;
    }
    return $poolSize;
}

function packNumber(string $ty, float $value): string
{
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
}

function encodeString(string $str, string $enc): string
{
    return match (\strtolower($enc)) {
        'hex' => \hex2bin($str) ?: '',
        'base64' => \base64_decode($str, false) ?: '',
        'utf16le', 'ucs2', 'ucs-2' => \mb_convert_encoding($str, 'UTF-16LE', 'UTF-8'),
        'latin1', 'binary' => \mb_convert_encoding($str, 'ISO-8859-1', 'UTF-8'),
        default => $str,
    };
}

function swapChunks(mixed $buff, int $width): object
{
    $b = coerceByteBuffer($buff);
    if ($b->length % $width !== 0) {
        throw new \RangeException('Buffer size must be a multiple of ' . ($width * 8) . '-bits');
    }
    $raw = $b->rawBytes();
    $out = '';
    for ($i = 0; $i < $b->length; $i += $width) {
        $out .= \strrev(\substr($raw, $i, $width));
    }
    $b->writeBytesAt(0, $out);
    return $b;
}

function allocUnsafeImpl(int $size): object
{
    return newByteBuffer(\str_repeat("\0", \max(0, $size)));
}

function allocUnsafeSlowImpl(int $size): object
{
    return newByteBuffer(\str_repeat("\0", \max(0, $size)));
}

function freezeImpl(mixed $buff): object
{
    return newByteBuffer(coerceByteBuffer($buff)->rawBytes());
}

function thawImpl(mixed $buff): object
{
    return newByteBuffer(coerceByteBuffer($buff)->rawBytes());
}

function writeInternal(string $ty, float $value, int $offset, mixed $buff): void
{
    $b = coerceByteBuffer($buff);
    $b->writeBytesAt($offset, packNumber($ty, $value));
}

function writeStringInternal(string $enc, int $offset, int $length, string $value, mixed $buff): int
{
    $b = coerceByteBuffer($buff);
    $bytes = encodeString($value, $enc);
    $limit = \max(0, $length);
    if (\strlen($bytes) > $limit) {
        $bytes = \substr($bytes, 0, $limit);
    }
    return $b->writeBytesAt($offset, $bytes);
}

function setAtOffsetImpl(int $val, int $offset, mixed $buff): void
{
    $b = coerceByteBuffer($buff);
    if ($offset >= 0 && $offset < $b->length) {
        $b->backing->bytes[$b->offset + $offset] = \chr($val & 0xff);
    }
}

function copyImpl(int $srcStart, int $srcEnd, mixed $src, int $targStart, mixed $targ): int
{
    $s = coerceByteBuffer($src);
    $t = coerceByteBuffer($targ);
    $start = \max(0, $srcStart);
    $end = \min($s->length, $srcEnd);
    if ($end <= $start) {
        return 0;
    }
    $slice = \substr($s->rawBytes(), $start, $end - $start);
    return $t->writeBytesAt($targStart, $slice);
}

function fillImpl(int $octet, int $start, int $end, mixed $buff): void
{
    $b = coerceByteBuffer($buff);
    $s = \max(0, $start);
    $e = \min($b->length, $end);
    if ($e <= $s) {
        return;
    }
    $b->writeBytesAt($s, \str_repeat(\chr($octet & 0xff), $e - $s));
}

function poolSize(): int
{
    return poolSizeState();
}

function setPoolSizeImpl(int $size): void
{
    poolSizeState($size);
}

function swap16Impl(mixed $buff): object
{
    return swapChunks($buff, 2);
}

function swap32Impl(mixed $buff): object
{
    return swapChunks($buff, 4);
}

function swap64Impl(mixed $buff): object
{
    return swapChunks($buff, 8);
}

function transcodeImpl(mixed $buff, string $from, string $to): object
{
    $raw = coerceByteBuffer($buff)->rawBytes();
    $utf8 = match (\strtolower($from)) {
        'utf16le', 'ucs2', 'ucs-2' => \mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE'),
        'latin1', 'binary' => \mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1'),
        default => $raw,
    };
    return newByteBuffer(encodeString($utf8, $to));
}
