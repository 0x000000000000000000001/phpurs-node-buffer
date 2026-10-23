<?php

// `Buffer` shares the immutable byte-string representation.
$exports = [];

$exports['allocUnsafeImpl'] = function ($size) {
    return str_repeat("\0", (int) $size);
};
$exports['allocUnsafeSlowImpl'] = function ($size) {
    return str_repeat("\0", (int) $size);
};
$exports['freezeImpl'] = function ($buff) {
    return $buff;
};
$exports['thawImpl'] = function ($buff) {
    return $buff;
};
$exports['poolSize'] = function () {
    return 8192;
};
$exports['setPoolSizeImpl'] = function ($size) {};
$exports['swap16Impl'] = function ($buff) {
    return $buff;
};
$exports['swap32Impl'] = function ($buff) {
    return $buff;
};
$exports['swap64Impl'] = function ($buff) {
    return $buff;
};
$exports['transcodeImpl'] = function ($buff, $from, $to) {
    return $buff;
};

return $exports;
