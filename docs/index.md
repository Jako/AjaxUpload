# AjaxUpload

AjaxUpload is an extra package for MODx Revolution. It displays an upload area
with [pqina/filepond](https://github.com/pqina/filepond) for uploading multiple
files. The upload queue can be filled and saved by Formit hooks. The uploaded
files can be attached to the FormIt mails and deleted after the form submission.

### Requirements

* MODX Revolution 2.8+
* PHP 7.4+

### Features

* Generate an upload area for uploading multiple files. 
* Uploaded files are stored in a cache folder, that is not accessible by the
  web server, until the form is submitted. Then they are saved with their
  original filename (optionally sanitized) in the target folder.
* FormIt hooks to prefill the upload queue, read the upload queue after form
  submission, attach the uploaded files to FormIt mails and delete them after
  the form submission.

### License

The project is licensed under the [GPLv2 license](https://github.com/Jako/AjaxUpload/LICENSE.md).

### Translations [![Default Lexicon](https://hosted.weblate.org/widget/modx-extras/ajaxupload/standard/svg-badge.svg)](https://hosted.weblate.org/projects/modx-extras/ajaxupload/)

Translations of the package can be made for the [Default Lexicon](https://hosted.weblate.org/projects/modx-extras/ajaxupload/standard/), the [Properties Lexicon](https://hosted.weblate.org/projects/modx-extras/ajaxupload/properties/) and the [System Setting Lexicon](https://hosted.weblate.org/projects/modx-extras/ajaxupload/system-settings/)
