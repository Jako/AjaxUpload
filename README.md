[![Default Lexicon](https://hosted.weblate.org/widget/modx-extras/ajaxupload/standard/svg-badge.svg)](https://hosted.weblate.org/projects/modx-extras/ajaxupload/)

# AjaxUpload

Display an upload area with [pqina/filepond](https://github.com/pqina/filepond)
for uploading multiple files in a form. The upload queues can be filled and
saved by FormIt hooks.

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

For more information please read the [documentation](https://jako.github.io/AjaxUpload/).

## Installation

MODX Package Management

## Usage

Install via package manager and use the snippets and the FormIt hooks.

## License

The project is licensed under the [GPLv2 license](https://github.com/Jako/AjaxUpload/blob/master/core/components/ajaxupload/docs/license.md).

## Translations

Translations of the package can be made for the [Default Lexicon](https://hosted.weblate.org/projects/modx-extras/ajaxupload/standard/), the [Properties Lexicon](https://hosted.weblate.org/projects/modx-extras/ajaxupload/properties/) and the [System Setting Lexicon](https://hosted.weblate.org/projects/modx-extras/ajaxupload/system-settings/)
