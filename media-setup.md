# FurnishMe V1.0 Local Media Setup

The public source is complete without the private overlay. It intentionally
includes no uncleared third-party furniture photographs. Missing media uses
the existing localized image fallbacks.

For an owner-approved local educational installation:

1. Extract the public source.
2. Extract the separate private media overlay beside the source.
3. Verify media installation prerequisites are available.
4. Run `scripts/install-media.ps1` before starting optional sample population.
5. Populate the isolated demonstration only after media installation.

```powershell
.\scripts\install-media.ps1 -Destination C:\path\to\FurnishMe -OverlayRoot C:\path\to\private-overlay
```

The helper validates the destination, manifest format, every SHA-256 and every
overlay path before copying. It only permits `public/static/catalog/products`,
`public/static/homepage`, `public/static/categories`, `public/static/brand`
and `public/static/derivatives/static`. Traversal, absolute paths, unexpected
subtrees and hash mismatches stop installation. Do not run it against Docker
8090, XAMPP or existing populated databases.
