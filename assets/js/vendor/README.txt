Cropper.js 2.2.0
================

JavaScript image cropper by Chen Fengyuan.

License:    MIT (the full text is in LICENSE, in this directory)
Repository: https://github.com/fengyuanchen/cropperjs
Source:     the dist/ directory of the npm package cropperjs@2.2.0
            (https://www.npmjs.com/package/cropperjs), copied as
            published, byte for byte.

Files
-----

cropper.js      The UMD bundle, unminified. This is the source of
                cropper.min.js.
cropper.min.js  The same bundle, minified. This is the file the
                plugin enqueues, under the handle tssg-cropperjs
                (src/Bootstrap/Enqueue/SettingsAssets.php).
LICENSE         The upstream MIT licence text.

Cropper.js 2 is built as custom elements (cropper-canvas,
cropper-image, cropper-selection, cropper-handle, among others)
that carry their own styles, so there is no stylesheet to ship or
enqueue. The plugin's own crop modal lives in
assets/js/admin/image-crop.js and assets/css/shared/image-crop.css.

Updating: replace cropper.js and cropper.min.js with the dist/
copies from the new package, refresh LICENSE if upstream changed
it, and change the version here and in readme.txt under
"Bundled libraries and data".
