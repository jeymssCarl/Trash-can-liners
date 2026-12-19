---
name: product-visual-content
description: Guides truthful, consistent product image selection, cropping, presentation, alt text, and upload handling for a product catalog.
---
# Product Visual Content Direction

Product imagery must accurately represent the actual products. Never generate or alter an image in a way that changes product color, dimensions, packaging, material, or features.

## Visual standards
- Prefer client-provided product photographs.
- Use consistent aspect ratios and predictable image containers.
- Preserve the full product and packaging where useful.
- Use neutral backgrounds when they improve clarity.
- Avoid stretching, excessive filters, misleading composites, or inconsistent crops.
- Provide a neutral placeholder when no approved image exists.
- Write concise, descriptive alt text; use empty alt text for purely decorative images.

## CMS and technical standards
- Validate MIME type, extension, and file size.
- Generate safe filenames.
- Prevent executable uploads.
- Store image files using Laravel Storage, not as binary database fields.
- Keep database records for paths and metadata only.
- Support multiple images, ordering, replacement, and deletion.
- Optimize image dimensions and formats without visibly degrading quality.
- Include uploaded images in backup planning.
