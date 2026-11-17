# Mockup Studio

Open `http://127.0.0.1/paperbell/mockup.php` or choose **Mockup Studio** in the Paperbell sidebar. The standalone editor uses the same login session as Paperbell and does not touch order or print queues.

## Workflow

1. Upload a background, select a pastel solid color, or use the included empty Matcha Café background. **Siapkan background AI** copies a prompt to generate a background in chat. The editor does not call a paid image API.
2. Import one or more PDFs and select the required pages. Pages are rasterized locally with the bundled PDF.js library at 1600 px high. Printed artwork is not redrawn or rearranged. The first blank-layout pages of Matcha B, C, G, H are included as starter examples from the original source PDFs.
3. Drag sheets, use the rotation handle above a sheet, resize with the bottom-right handle, or enter numbers in the inspector. All paper objects keep the 148:210 A5 aspect ratio; resizing changes their display scale. Props keep their own aspect ratios. Paper imports should use an A5 page image; other aspect ratios are fitted uniformly inside the A5 sheet with white margins, without stretching artwork.
4. Adjust the stacking order, **Ketebalan tepi kertas** (0–40 canvas pixels), and optional 6-hole or 20-hole punches. Thickness is a visual edge effect, not a physical sheet count. Existing projects default to the original 4 px edge. The 6-hole template uses centres at 35, 54, 73, 137, 156, 175 mm from the top. Check actual binding compatibility for the physical product. This is a visual mockup, not a print template.
5. Export a 2000 × 2000 PNG. Selection handles and crop guides are excluded. The 10% guide is a composition aid, not a guarantee of Etsy's crop on every device.

Backgrounds are center-cropped to a square. Artwork imports retain the complete page. Transparent PNG props are supported. The editor has no server upload: imported files and projects stay in the browser unless the user downloads them.

## Saving

The latest project auto-saves into IndexedDB in the current browser and origin. **Simpan proyek** downloads a portable JSON file containing the background, artworks, props and object transforms. **Buka proyek** restores it. Use downloaded projects as durable backups; browser storage may be cleared. Ctrl+S saves a project. Ctrl+Z / Ctrl+Shift+Z undo / redo, arrow keys nudge the selected object, Shift+arrows nudge faster, Delete removes it.

The editor accepts at most 60 objects, 30 MB per uploaded image, 60 MB per PDF, and 120 MB per project. The page picker shows the first 80 pages. Project validation rejects remote asset URLs and executable image formats. Built-in examples are same-origin assets. Existing credentials and marketplace data are not exposed to the editor.

## Validation

`node tests/MockupCoreTest.mjs` verifies A5 geometry, rotation transforms, hit-testing, centered layouts, prop placement and project validation. Browser checks should cover PDF import, dragging, rotation, PNG export, project round trip and restoring browser auto-save. PHP lint: `C:\xampp\php\php.exe -l mockup.php`.
