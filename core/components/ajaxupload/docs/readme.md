# AjaxUpload

Display an upload area with [pqina/filepond](https://github.com/pqina/filepond)
for uploading multiple files in a form. The upload queues can be filled and
saved by FormIt hooks.

- Author: Thomas Jakobi <office@treehillstudio.com>
- License: GNU GPLv2

## Features

With the snippet an upload area for uploading multiple files in a form is
generated.

The uploaded files are stored in a cache folder, that is not accessible by the
web server, until the form is submitted. Then they are saved with their original
filename (optionally sanitized) in the target folder.

With two FormIt hooks the upload queues can be pre-filled from FormIt field
value and saved into FormIt field value. With two other FormIt hooks the
uploaded files can be attached to the FormIt mails and deleted after the form
submit.

## Installation

MODX Package Management

## Documentation

For more information please read the documentation on https://jako.github.io/AjaxUpload/

## GitHub Repository

https://github.com/Jako/AjaxUpload

## Third party code

This extra uses the code of third party software, for which we are thankful.

https://github.com/pqina/filepond
https://github.com/pqina/filepond-server-php

## Third party licenses

This extra includes third party software, for which we are thankful.

* league/mime-type-detection@1.17.0 [MIT]