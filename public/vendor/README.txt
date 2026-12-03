Locally hosted browser dependencies

These are fixed copies of dependencies already used by the application.
manifest.json records exact upstream versions, source URLs and SHA-384 hashes.
Blade templates use integrity attributes matching these files. Keep those
attributes and the manifest synchronized when upgrading a dependency.

Preserve each upstream package's copyright notices and license terms:
ApexCharts: https://github.com/apexcharts/apexcharts.js
Leaflet: https://github.com/Leaflet/Leaflet/blob/v1.9.4/LICENSE
FullCalendar: https://github.com/fullcalendar/fullcalendar/blob/v6.1.15/LICENSE.md
html5-qrcode: https://github.com/mebjas/html5-qrcode/blob/v2.3.8/LICENSE
Cropper.js: https://github.com/fengyuanchen/cropperjs/blob/v1.6.2/LICENSE

The exact copies here do not auto-update. Review upstream fixes, then replace
the assets and verify both their checksums and affected UI workflows.
