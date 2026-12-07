# Maintaining the viewer

The WordPress basename is riffside-3d-product-image-viewer/riffside-3d-product-image-viewer.php. Keep its header version and VERSION constant in sync. A site with an existing custom installation needs a separate data migration.

The bundled Google model-viewer module is v4.4.0. Preserve its license and the bundled third-party notices. Build with Python 3 and tools/package.py. Upload the ZIP to an isolated WordPress and WooCommerce install and test attachment upload, hotspot editing and storefront rendering before publishing a release.
