# FurnishMe storefront media

The recommended [populated Docker evaluation](docs/docker-installation.md)
builds with the media bundled in `public/static/`. It includes images for all
38 fixture products, five homepage hero images, five category icons, two
historical compatibility images, and 81 responsive WebP derivatives. The
furniture imagery is AI-generated and illustrates the fictional catalogue.
Seven existing authorized FurnishMe branding files are retained at their
original hashes. See the [media provenance manifest](docs/media-provenance.csv)
and [image credits](docs/image-credits.md).

No separate media download, private overlay, manual image migration,
external image service, or image API key is needed. Keep the bundled files
in place before generating sample data so the installer can assign every
fixture image path.

## Historical private FDL-08D media overlay

The former public package used localized fallbacks for absent original media.
For authorized local educational use, the original workflow extracted a
separate private overlay beside a matching private release and verified it
before sample generation. The following records that historical command.
Use the overlay only with its matching authorized private release. Keep it out
of the public checkout and Docker build context.

```powershell
.\scripts\install-media.ps1 -Destination C:\path\to\FurnishMe -OverlayRoot C:\path\to\private-overlay
```

The helper validates the destination, manifest format, every SHA-256 and every
overlay path before copying. It only permits `public/static/catalog/products`,
`public/static/homepage`, `public/static/categories`, `public/static/brand`
and `public/static/derivatives/static`, plus historical filenames beginning
with `public/static/product-`. Traversal, absolute paths, unexpected subtrees
and hash mismatches stop installation.
