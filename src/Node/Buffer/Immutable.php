<?php

// Shared mutable byte-slice view backing both ImmutableBuffer and Buffer so
// `slice` shares memory and `freeze`/`thaw` clone safely while `__toString()`
// stays directly usable with PHP string I/O functions.
if (!\class_exists(\Node\Buffer\Immutable\ByteBuffer::class, false)) {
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

$encodeStr = static function (string $str, string $enc): string {
    return match (\strtolower($enc)) {
        'hex' => \hex2bin($str) ?: '',
        'base64' => \base64_decode($str, false) ?: '',
        'utf16le', 'ucs2', 'ucs-2' => \mb_convert_encoding($str, 'UTF-16LE', 'UTF-8'),
        'latin1', 'binary' => \mb_convert_encoding($str, 'ISO-8859-1', 'UTF-8'),
        default => $str,
    };
};

$decodeStr = static function (string $raw, string $enc): string {
    return match (\strtolower($enc)) {
        'hex' => \bin2hex($raw),
        'base64' => \base64_encode($raw),
        'utf16le', 'ucs2', 'ucs-2' => \mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE'),
        'latin1', 'binary' => \mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1'),
        default => $raw,
    };
};

$exports = [];

$exports['showImpl'] = static function ($buff): string {
    $raw = ByteBuffer::coerce($buff)->rawBytes();
    if ($raw === '') {
        return '<Buffer>';
    }
    $shown = \strlen($raw) > 50 ? \substr($raw, 0, 50) : $raw;
    $hex = \rtrim(\chunk_split(\bin2hex($shown), 2, ' '));
    $more = \strlen($raw) > 50 ? ' ... ' . (\strlen($raw) - 50) . ' more bytes' : '';
    return '<Buffer ' . $hex . $more . '>';
};

$exports['eqImpl'] = static function ($a, $b): bool {
    return ByteBuffer::coerce($a)->rawBytes() === ByteBuffer::coerce($b)->rawBytes();
};

$exports['compareImpl'] = static function ($a, $b): int {
    return \strcmp(ByteBuffer::coerce($a)->rawBytes(), ByteBuffer::coerce($b)->rawBytes());
};

$exports['comparePartsImpl'] = static function (
    $src,
    $target,
    $targetStart,
    $targetEnd,
    $sourceStart,
    $sourceEnd,
): int {
    $source = \substr(
        ByteBuffer::coerce($src)->rawBytes(),
        (int) $sourceStart,
        \max(0, (int) $sourceEnd - (int) $sourceStart),
    );
    $part = \substr(
        ByteBuffer::coerce($target)->rawBytes(),
        (int) $targetStart,
        \max(0, (int) $targetEnd - (int) $targetStart),
    );
    $cmp = \strcmp($source, $part);
    return $cmp < 0 ? -1 : ($cmp > 0 ? 1 : 0);
};

$exports['alloc'] = static function ($size): ByteBuffer {
    return ByteBuffer::fromRaw(\str_repeat("\0", \max(0, (int) $size)));
};

$exports['fromArray'] = static function ($octets): ByteBuffer {
    $out = '';
    foreach ($octets as $octet) {
        $out .= \chr(((int) $octet) & 0xff);
    }
    return ByteBuffer::fromRaw($out);
};

$exports['toArray'] = static function ($buff): array {
    $raw = ByteBuffer::coerce($buff)->rawBytes();
    if ($raw === '') {
        return [];
    }
    return \array_values(\unpack('C*', $raw));
};

$exports['toArrayBuffer'] = static function ($buff): string {
    return ByteBuffer::coerce($buff)->rawBytes();
};

$exports['fromArrayBuffer'] = static function ($ab): ByteBuffer {
    return ByteBuffer::fromRaw((string) $ab);
};

$exports['fromStringImpl'] = static function ($str, $encoding) use ($encodeStr): ByteBuffer {
    return ByteBuffer::fromRaw($encodeStr((string) $str, (string) $encoding));
};

$exports['readImpl'] = static function ($ty, $offset, $buff): float {
    $raw = ByteBuffer::coerce($buff)->rawBytes();
    $sub = \substr($raw, (int) $offset);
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
};

$exports['readStringImpl'] = static function ($enc, $start, $end, $buff) use ($decodeStr): string {
    $raw = ByteBuffer::coerce($buff)->rawBytes();
    $sub = \substr($raw, (int) $start, \max(0, (int) $end - (int) $start));
    return $decodeStr($sub, (string) $enc);
};

$exports['toStringImpl'] = static function ($enc, $buff) use ($decodeStr): string {
    return $decodeStr(ByteBuffer::coerce($buff)->rawBytes(), (string) $enc);
};

$exports['toStringSubImpl'] = static function ($enc, $start, $end, $buff) use ($decodeStr): string {
    $raw = ByteBuffer::coerce($buff)->rawBytes();
    $sub = \substr($raw, (int) $start, \max(0, (int) $end - (int) $start));
    return $decodeStr($sub, \is_string($enc) ? $enc : 'utf8');
};

$exports['getAtOffsetImpl'] = static function ($offset, $buff): ?int {
    $b = ByteBuffer::coerce($buff);
    $offset = (int) $offset;
    if ($offset < 0 || $offset >= $b->length) {
        return null;
    }
    return \ord($b->backing->bytes[$b->offset + $offset]);
};

$exports['sliceImpl'] = static function ($start, $end, $buff): ByteBuffer {
    $b = ByteBuffer::coerce($buff);
    $s = (int) $start;
    $e = (int) $end;
    if ($s < 0) {
        $s = \max(0, $b->length + $s);
    }
    if ($e < 0) {
        $e = \max(0, $b->length + $e);
    }
    $s = \min($s, $b->length);
    $e = \min($e, $b->length);
    return new ByteBuffer($b->backing, $b->offset + $s, \max(0, $e - $s));
};

$exports['concat'] = static function ($buffs): ByteBuffer {
    $out = '';
    foreach ($buffs as $b) {
        $out .= ByteBuffer::coerce($b)->rawBytes();
    }
    return ByteBuffer::fromRaw($out);
};

$exports['concatToLength'] = static function ($buffs, $totalLength): ByteBuffer {
    $len = \max(0, (int) $totalLength);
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
};

$exports['size'] = static function ($buff): int {
    return ByteBuffer::coerce($buff)->length;
};

return $exports;
