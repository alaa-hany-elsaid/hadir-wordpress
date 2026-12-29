# WordPress.org assets

These files go in the plugin's SVN `/assets` folder (not in trunk):

| File | Use |
|---|---|
| banner-772x250.png, banner-1544x500.png | Plugin page banner (English) |
| banner-772x250-rtl.png, banner-1544x500-rtl.png | Banner for right-to-left (Arabic) visitors |
| icon-128x128.png, icon-256x256.png | Plugin icon |
| screenshot-N.png | Screenshots, numbered as in readme.txt «Screenshots» |

The WordPress.org build is `bin/build-zip.sh --wporg` (no self-updater, no Update URI header).
