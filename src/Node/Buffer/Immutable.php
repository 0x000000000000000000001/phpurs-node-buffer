<?php
declare(strict_types=1);

namespace Node\Buffer\Immutable;

// Shared mutable byte-slice view backing both ImmutableBuffer and Buffer so
// `slice` shares memory and `freeze`/`thaw` clone safely while `__toString()`
// stays directly usable with PHP string I/O functions.
if (!\class_exists(ByteBuffer::class, false)) {
    final class ByteBuffer implements \Stringable
    {
        public \stdClass $backing;
        public int $offset;
        public int $length;

        public function __construct(\stdClass $backing, int $offset, int $length)
        {
            $this->backing = $backing;
            $this->offset = $offset;
            $this->length = \max(0, $length);
        }

        public static function fromRaw(string $bytes): self
        {
            $backing = new \stdClass();
            $backing->bytes = $bytes;
            return new self($backing, 0, \strlen($bytes));
        }

        public static function coerce(mixed $buff): self
        {
            return $buff instanceof self ? $buff : self::fromRaw((string) $buff);
        }

        public function rawBytes(): string
        {
            if ($this->offset === 0 && $this->length === \strlen($this->backing->bytes)) {
                return $this->backing->bytes;
            }
            return \substr($this->backing->bytes, $this->offset, $this->length);
        }

        public function writeBytesAt(int $pos, string $data): int
        {
            if ($pos < 0 || $pos >= $this->length) {
                return 0;
            }
            $n = \min(\strlen($data), $this->length - $pos);
            if ($n <= 0) {
                return 0;
            }
            $this->backing->bytes = \substr_replace(
                $this->backing->bytes,
                \substr($data, 0, $n),
                $this->offset + $pos,
                $n,
            );
            return $n;
        }

        public function __toString(): string
        {
            return $this->rawBytes();
        }
    }
}

function encodeStr(string $str, string $enc): string
{
    return match (\strtolower($enc)) {
        'hex' => \hex2bin($str) ?: '',
        'base64' => \base64_decode($str, false) ?: '',
        'utf16le', 'ucs2', 'ucs-2' => \mb_convert_encoding($str, 'UTF-16LE', 'UTF-8'),
        'latin1', 'binary' => \mb_convert_encoding($str, 'ISO-8859-1', 'UTF-8'),
        default => $str,
    };
}

function decodeStr(string $raw, string $enc): string
{
    return match (\strtolower($enc)) {
        'hex' => \bin2hex($raw),
        'base64' => \base64_encode($raw),
        'utf16le', 'ucs2', 'ucs-2' => \mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE'),
        'latin1', 'binary' => \mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1'),
        default => $raw,
    };
}

function showImpl(mixed $buff): string
{
    $raw = ByteBuffer::coerce($buff)->rawBytes();
    if ($raw === '') {
        return '<Buffer>';
    }
    $shown = \strlen($raw) > 50 ? \substr($raw, 0, 50) : $raw;
    $hex = \rtrim(\chunk_split(\bin2hex($shown), 2, ' '));
    $more = \strlen($raw) > 50 ? ' ... ' . (\strlen($raw) - 50) . ' more bytes' : '';
    return '<Buffer ' . $hex . $more . '>';
}

function eqImpl(mixed $a, mixed $b): bool
{
    return ByteBuffer::coerce($a)->rawBytes() === ByteBuffer::coerce($b)->rawBytes();
}

function compareImpl(mixed $a, mixed $b): int
{
    return \strcmp(ByteBuffer::coerce($a)->rawBytes(), ByteBuffer::coerce($b)->rawBytes());
}

function comparePartsImpl(
    mixed $src,
    mixed $target,
    int $targetStart,
    int $targetEnd,
    int $sourceStart,
    int $sourceEnd,
): int {
    $source = \substr(
        ByteBuffer::coerce($src)->rawBytes(),
        $sourceStart,
        \max(0, $sourceEnd - $sourceStart),
    );
    $part = \substr(
        ByteBuffer::coerce($target)->rawBytes(),
        $targetStart,
        \max(0, $targetEnd - $targetStart),
    );
    $cmp = \strcmp($source, $part);
    return $cmp < 0 ? -1 : ($cmp > 0 ? 1 : 0);
}

function alloc(int $size): ByteBuffer
{
    return ByteBuffer::fromRaw(\str_repeat("\0", \max(0, $size)));
}

function fromArray(array $octets): ByteBuffer
{
    $out = '';
    foreach ($octets as $octet) {
        $out .= \chr(((int) $octet) & 0xff);
    }
    return ByteBuffer::fromRaw($out);
}

function toArray(mixed $buff): array
{
    $raw = ByteBuffer::coerce($buff)->rawBytes();
    if ($raw === '') {
        return [];
    }
    $unpacked = \unpack('C*', $raw);
    return $unpacked === false ? [] : \array_values($unpacked);
}

function toArrayBuffer(mixed $buff): string
{
    return ByteBuffer::coerce($buff)->rawBytes();
}

function fromArrayBuffer(mixed $ab): ByteBuffer
{
    return ByteBuffer::fromRaw((string) $ab);
}

function fromStringImpl(string $str, string $encoding): ByteBuffer
{
    return ByteBuffer::fromRaw(encodeStr($str, $encoding));
}

function readImpl(string $ty, int $offset, mixed $buff): float
{
    $raw = ByteBuffer::coerce($buff)->rawBytes();
    $sub = \substr($raw, $offset);
    return (float) match ($ty) {
        'UInt8' => \unpack('C', $sub)[1],
        'Int8' => \unpack('c', $sub)[1],
        'UInt16LE' => \unpack('v', $sub)[1],
        'UInt16BE' => \unpack('n', $sub)[1],
        'Int16LE' => \unpack('s', \pack('S', \unpack('v', $sub)[1]))[1],
        'Int16BE' => \unpack('s', \pack('S', \unpack('n', $sub)[1]))[1],
        'UInt32LE' => \unpack('V', $sub)[1],
        'UInt32BE' => \unpack('N', $sub)[1],
        'Int32LE' => \unpack('l', \pack('L', \unpack('V', $sub)[1]))[1],
        'Int32BE' => \unpack('l', \pack('L', \unpack('N', $sub)[1]))[1],
        'FloatLE' => \unpack('g', $sub)[1],
        'FloatBE' => \unpack('G', $sub)[1],
        'DoubleLE' => \unpack('e', $sub)[1],
        'DoubleBE' => \unpack('E', $sub)[1],
        default => 0.0,
    };
}

function readStringImpl(string $enc, int $start, int $end, mixed $buff): string
{
    $raw = ByteBuffer::coerce($buff)->rawBytes();
    $sub = \substr($raw, $start, \max(0, $end - $start));
    return decodeStr($sub, $enc);
}

function toStringImpl(string $enc, mixed $buff): string
{
    return decodeStr(ByteBuffer::coerce($buff)->rawBytes(), $enc);
}

function toStringSubImpl(mixed $enc, int $start, int $end, mixed $buff): string
{
    $raw = ByteBuffer::coerce($buff)->rawBytes();
    $sub = \substr($raw, $start, \max(0, $end - $start));
    return decodeStr($sub, \is_string($enc) ? $enc : 'utf8');
}

function getAtOffsetImpl(int $offset, mixed $buff): ?int
{
    $b = ByteBuffer::coerce($buff);
    if ($offset < 0 || $offset >= $b->length) {
        return null;
    }
    return \ord($b->backing->bytes[$b->offset + $offset]);
}

function sliceImpl(int $start, int $end, mixed $buff): ByteBuffer
{
    $b = ByteBuffer::coerce($buff);
    if ($start < 0) {
        $start = \max(0, $b->length + $start);
    }
    if ($end < 0) {
        $end = \max(0, $b->length + $end);
    }
    $start = \min($start, $b->length);
    $end = \min($end, $b->length);
    return new ByteBuffer($b->backing, $b->offset + $start, \max(0, $end - $start));
}

function concat(array $buffs): ByteBuffer
{
    $out = '';
    foreach ($buffs as $b) {
        $out .= ByteBuffer::coerce($b)->rawBytes();
    }
    return ByteBuffer::fromRaw($out);
}

function concatToLength(array $buffs, int $totalLength): ByteBuffer
{
    $len = \max(0, $totalLength);
    $out = '';
    foreach ($buffs as $b) {
        $out .= ByteBuffer::coerce($b)->rawBytes();
        if (\strlen($out) >= $len) {
            break;
        }
    }
    if (\strlen($out) < $len) {
        $out .= \str_repeat("\0", $len - \strlen($out));
    } elseif (\strlen($out) > $len) {
        $out = \substr($out, 0, $len);
    }
    return ByteBuffer::fromRaw($out);
}

function size(mixed $buff): int
{
    return ByteBuffer::coerce($buff)->length;
}
