<?php

namespace TreehillStudio\AjaxUpload\FilePond\Helper;

class UniqueIdDispenser
{
    /**
     * Create a random, not guessable transfer id (32 hexadecimal characters)
     *
     * @return string
     */
    public static function dispense(): string
    {
        return bin2hex(random_bytes(16));
    }
}
