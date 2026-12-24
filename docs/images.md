# Image Storage and Transforms

Every site has two choices to make: where uploaded images are stored, and what resizes them. The starter is set up for Amazon S3 and AWS serverless transforms, and Craft resizes images until the serverless URL is set. This page covers what to change for other setups.

| Setup                                             | Originals stored on     | Resized by   | Resized images served from |
| ------------------------------------------------- | ----------------------- | ------------ | -------------------------- |
| [S3 and serverless](#s3-and-serverless) (default) | S3                      | AWS          | The serverless URL         |
| [S3 without serverless](#s3-without-serverless)   | S3                      | Craft        | `web/imager`, or S3        |
| [No AWS](#no-aws)                                 | The web server          | Craft        | `web/imager`               |
| [Servd](#servd)                                   | Servd                   | Servd        | Servd's CDN                |
| [Servd and AWS together](#servd-and-aws-together) | Servd or S3, per volume | Servd or AWS | Servd's CDN or AWS         |

The `Image` component resizes images with [Imager X](https://imager-x.spacecat.ninja/). The `transformer` setting in `config/imager-x.php` decides which service does the work.

When Craft resizes an image and can't read the original, the image is left out of the page and the reason goes to Craft's logs. AWS and Servd resize an image when a browser requests it, so a problem there shows up as a broken image.

## S3 and serverless

Set the `S3_*` and `IMAGERX_SERVERLESS_*` variables in `.env`. No code changes are needed.

The [AWS image handler](https://github.com/spacecatninja/craft-imager-x-aws-serverless-transformer) has to be set up in AWS first, with access to the same bucket.

## S3 without serverless

Set the `S3_*` variables and leave `IMAGERX_SERVERLESS_DISTRIBUTION_URL` blank. Craft downloads each original from S3, resizes it, and saves the result in `web/imager`.

That suits a single server with a persistent disk. If the site runs on several servers, or loses its disk on deploy, use [serverless](#s3-and-serverless) instead. Imager X only looks for resized images on its own disk, so every server resizes each image again, and so does every deploy that clears the disk.

### Serving resized images from S3

Imager X can also upload the resized images to S3, so visitors load them from S3 or CloudFront instead of the web server. This doesn't reduce the resizing: each server still resizes every image itself, then uploads it.

Imager X never deletes its uploads. When an image is deleted in Craft, its resized copies stay public on S3 until someone deletes them from the bucket's `_transforms` folder.

To set it up:

1. Install the storage driver:

   ```shell
   ddev composer require spacecatninja/imager-x-aws-storage-driver
   ddev craft plugin/install imager-x-aws-storage-driver
   ```

2. In `config/imager-x.php`, add this above `return`:

   ```php
   // Craft skips folders that start with an underscore when it indexes a volume
   $transformsFolder = trim(App::env('S3_SUBFOLDER') . '/_transforms', '/');
   ```

   Then add these settings:

   ```php
   'imagerUrl' => rtrim(App::env('S3_BASE_URL'), '/') . "/$transformsFolder/",
   'storages' => ['aws'],
   'storageConfig' => [
       'aws' => [
           'accessKey' => App::env('S3_ACCESS_KEY_ID'),
           'secretAccessKey' => App::env('S3_SECRET_ACCESS_KEY'),
           'region' => App::env('S3_BUCKET_REGION'),
           'bucket' => App::env('S3_BUCKET'),
           'folder' => $transformsFolder,
           // Leave out if the bucket uses ACLs
           'disableACL' => true,
           // Clears CloudFront's copy when an image is replaced. Every upload counts as one
           // invalidation path, and AWS charges for those after the first 1,000 a month.
           'cloudfrontInvalidateEnabled' => (bool) App::env('S3_CLOUDFRONT_DISTRIBUTION_ID'),
           'cloudfrontDistributionId' => App::env('S3_CLOUDFRONT_DISTRIBUTION_ID'),
       ],
   ],
   ```

3. Run `ddev craft imager-x/clear-caches/transforms-cache`, and `php craft imager-x/clear-caches/transforms-cache` on each server. Images resized before the change aren't uploaded until they're resized again.

## No AWS

In the control panel, create a Local Folder filesystem in **Settings → Filesystems**, then choose it for the Assets volume in **Settings → Assets**. Leave the `S3_*` and `IMAGERX_SERVERLESS_*` variables blank.

This needs a single server with a persistent disk, because both the originals and the resized images are stored on it.

## Servd

[Servd](https://servd.host/) doesn't guarantee that [files on its local disk persist](https://servd.host/docs/the-servd-plugin), so store images on its asset platform. Servd also resizes them.

1. Install the plugin:

   ```shell
   ddev composer require servd/craft-asset-storage
   ddev craft plugin/install servd-asset-storage
   ```

2. Add `SERVD_PROJECT_SLUG` and `SERVD_SECURITY_KEY` to your local `.env`, with the values from the [Assets page](https://app.servd.host/project-assets) of the Servd dashboard. Don't enter them in the plugin's settings, which would save them in project config.

3. In the control panel, create a **Servd Asset Storage** filesystem in **Settings → Filesystems**, with the handle `servd`. Choose it for the Assets volume in **Settings → Assets**. If several volumes use it, give each one its own subpath.

4. In `config/imager-x.php`, change the transformer:

   ```php
   'transformer' => 'servd',
   ```

Changing a volume's filesystem doesn't move its files. On a site that already has images, copy them over separately.

## Servd and AWS together

Use this when some volumes are on Servd and others are on S3 with serverless transforms, such as while moving from one to the other.

Neither service can resize the other's images. The `servd` transformer returns nothing for an image on S3, and the serverless one builds a URL that doesn't work for an image on Servd. The `Image` component has to choose one for each image.

1. Follow steps 1 to 3 for [Servd](#servd), choosing the new filesystem only for the volumes that use it. Leave the transformer in `config/imager-x.php` as it is.

2. In `templates/_components/image.twig`, add this above the comment that starts "Use either our default transform":

   ```twig
   {# Images on the Servd filesystem need Servd's transformer #}
   {% set transformerOverride = image and image.volume.fs.handle == 'servd' ? { transformer: 'servd' } : {} %}
   ```

3. At the end of the same file, change `imagerOverrides` to include it:

   ```twig
   imagerOverrides: useDefaultTransform ? transformerOverride|merge({
     fillTransforms: 'auto',
     autoFillCount: transformAutofillCount,
     allowUpscale: false,
   }) : transformerOverride,
   ```

This only affects the `Image` component. Any other template that calls Imager X directly has to pass the `transformer` override itself.
