# eXeLearning Content Type for the Moodle Content Bank

[![Moodle Plugin CI](https://github.com/ateeducacion/moodle-contenttype_exelearning/actions/workflows/moodle-ci.yml/badge.svg?branch=main)](https://github.com/ateeducacion/moodle-contenttype_exelearning/actions/workflows/moodle-ci.yml)
[![Codecov](https://codecov.io/gh/ateeducacion/moodle-contenttype_exelearning/graph/badge.svg)](https://codecov.io/gh/ateeducacion/moodle-contenttype_exelearning)
[![Latest release](https://img.shields.io/github/v/release/ateeducacion/moodle-contenttype_exelearning)](https://github.com/ateeducacion/moodle-contenttype_exelearning/releases/latest)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue.svg)](LICENSE)

<a href="https://moodle-playground.com/?blueprint-url=https%3A%2F%2Fraw.githubusercontent.com%2Fateeducacion%2Fmoodle-contenttype_exelearning%2Fmain%2Fblueprint.json" target="_blank" rel="noopener noreferrer"><img src="https://raw.githubusercontent.com/ateeducacion/action-moodle-playground-pr-preview/refs/heads/main/assets/playground-preview-button.svg" alt="Try it in Moodle Playground" width="224"></a>

Moodle content bank plugin that lets teachers and content creators upload
[eXeLearning](https://exelearning.net/) packages (`.elpx` and HTML5 `.zip`
exports) into the content bank, store and reuse them, and **view them rendered
inline**. The browser reads the original archive inside a sandboxed viewer.
Opening a restored course does not extract files into Moodle storage.
Upload and replacement still prepare thumbnails and existing file links.

Click **Try it in Playground** to open `main` in Moodle Playground with a
sample package already in the content bank. The plugin displays the files
included in each package. For editing and grading, use
[`mod_exelearning`](https://github.com/exelearning/moodle-mod_exelearning).

## Features

- Upload eXeLearning packages to the content bank: native `.elpx` projects and
  HTML5 `.zip` web exports.
- Render the package inline in the content bank visualizer (sandboxed iframe
  serving the package `index.html` and its assets).
- Keep the original package available for **download** and **copy**.
- Use the package screenshot as the content thumbnail when the export includes
  one, falling back to the plugin icon otherwise.
- Stores no personal data (null privacy provider).

## Accepted file types

Both `.elpx` and `.zip` are accepted. The real marker is an `index.html` entry
at the archive root, which every eXeLearning export includes; a `.zip` that is
not an eXeLearning export (no `index.html` at the root) is rejected with a clear
message.

Before saving an upload or replacement, the content bank checks the reader's
limits of 250 MiB compressed, 500 MiB expanded and 5,000 files. Directory entries
do not count as files. A rejected replacement leaves the original package and
its extracted files in place.

Extraction still limits all archives to 10,000 entries and 10,000 folders,
255 characters per path or filename, and 100 times the compressed size
(with at least 10 MiB allowed). Older packages remain available for download.
If one exceeds the reader limits the preview explains why it cannot open.

## Compatibility

The plugin requires **Moodle 4.4** or later. The
[CI workflow](.github/workflows/moodle-ci.yml) runs PHPUnit and Behat on
pull requests and pushes to `main` with these combinations.

| Moodle branch | PHP with PostgreSQL | PHP with MariaDB |
| ------------- | ------------------- | ---------------- |
| 4.4.x         | 8.1                 | 8.3              |
| 4.5.x (LTS)   | 8.3                 | 8.1              |
| 5.0.x         | 8.2                 | 8.4              |
| 5.1.x         | 8.4                 | 8.2              |
| 5.2.x         | 8.3                 | 8.4              |
| 5.3.x (LTS)   | 8.4                 | 8.3              |

Use a modern browser with JavaScript enabled.

## Installation

Download the `contenttype_exelearning-*.zip` asset from the
[latest release](https://github.com/ateeducacion/moodle-contenttype_exelearning/releases/latest).
The plugin ships independently of the eXeLearning editor.

### Installing via uploaded ZIP file (recommended)

1. Log in to your Moodle site as an admin and go to
   _Site administration > Plugins > Install plugins_.
2. Upload the ZIP file. The plugin type should be detected automatically
   (`contenttype`).
3. Check the plugin validation report and finish the installation.

### Installing manually

1. Extract the downloaded ZIP.
2. Place the extracted contents in
   `{your/moodle/dirroot}/contentbank/contenttype/exelearning`.
3. Log in as an admin and go to _Site administration > Notifications_ (or run
   `php admin/cli/upgrade.php`) to complete the installation.

## Usage

1. Open the **Content bank** (at system, category or course level).
2. Click **Upload** and choose an `.elpx` or `.zip` eXeLearning package.
3. Open the item to view it rendered inline. Use **Download** to get the
   original package or **Copy** to reuse it.

## Capabilities

* `contenttype/exelearning:access` — access eXeLearning content in the content bank.
* `contenttype/exelearning:upload` — upload new eXeLearning content.

## Development

For local development, the Docker stack, `moodle-plugin-ci` usage, the CI matrix
and packaging, see [DEVELOPMENT.md](DEVELOPMENT.md).

## Support

For issues or suggestions, use the **Issues** section in the
[GitHub repository](https://github.com/ateeducacion/moodle-contenttype_exelearning/issues).

## License

This project is licensed under **GPL v3 or later**.

Copyright 2025-2027 Área de Tecnología Educativa.

## Author and Contact

Developed by the **Área de Tecnología Educativa** of the Government of the
Canary Islands.

- **Email:** [ate.educacion@gobiernodecanarias.org](mailto:ate.educacion@gobiernodecanarias.org)
- **Web:** [www3.gobiernodecanarias.org/medusa/ecoescuela/ate/](https://www3.gobiernodecanarias.org/medusa/ecoescuela/ate/)
