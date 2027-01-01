# GeilePlakate Sans

The display face of the public website, version 1.004. It is made from URW Nimbus Sans Bold
(`NimbusSans-Bold.otf`, unchanged, from https://github.com/ArtifexSoftware/urw-base35-fonts): narrowed,
thickened, corners rounded, edges slightly roughened, spacing tightened. No outline comes from any other
typeface. Font and scripts are under the GNU AGPL 3.0; the fonts also carry the URW exception for
PostScript and PDF files (see `public/assets/vendor/nimbus-sans-LICENSE.txt`).

To rebuild the file the website serves:

```sh
pip install fonttools skia-pathops brotli
python3 tools/font/build.py
```
