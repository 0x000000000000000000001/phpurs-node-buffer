<?php

$exports = [];

$exports['byteLengthImpl'] = function ($str, $enc) {
    return strlen($str);
};

return $exports;
