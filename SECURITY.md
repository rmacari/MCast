# MCast Security Policy

## Supported Versions

Security fixes are provided for the **latest published release** (or active release candidate) of MCast from `https://github.com/rmacari/MCast` (`ghcr.io/rmacari/mcast-release`) and the current `main` branch. Older versions and superseded tags are not maintained.

| Version | Supported |
| ------- | --------- |
| Latest Release / Active RC (`main`) | :white_check_mark: |
| Older Versions / Tags | :x: |

## Reporting a Vulnerability

Please **do not** disclose unpatched security vulnerabilities in public GitHub Issues, discussions, or pull requests.

To report a security issue privately, contact the MCast maintainer through the official project website at **https://mcast.com.br** with:

- A clear description of the vulnerability and its potential impact;
- The affected MCast version/tag (or commit hash);
- Reproduction steps or a minimal proof of concept.

> Note: GitHub Private Vulnerability Reporting is currently disabled on `rmacari/MCast`. Once enabled in repository settings, confidential reports may also be submitted via GitHub Security Advisories.

## In Scope

Vulnerabilities in MCast-maintained code in `https://github.com/rmacari/MCast`, including:

- Core MCast web application and API endpoints;
- Installer and migration tooling (`docker.sh`, `migrate-from-azuracast.sh`, migration wizard);
- Public player, Live Chat, Station Website generator, and AI Announcers;
- MCast-specific audio processing integrations (Clive Audio Processor, Stereo Tool configuration, Internal Processing).

## Upstream & Out of Scope

MCast is a fork of **AzuraCast** and incorporates several upstream open-source and third-party components. Vulnerabilities originating solely in upstream projects should be reported directly to their respective maintainers:

- **AzuraCast** (upstream base project — `https://github.com/AzuraCast/AzuraCast/security/advisories/new`)
- **Liquidsoap**, **Icecast**, **SHOUTcast**
- **Stereo Tool** (Thimeo)
- **Nginx**, **PHP**, **MariaDB**, **Redis**
- **Vue.js**, **Slim Framework**, and third-party Composer/npm dependencies

If an upstream vulnerability also affects MCast's integration or requires updating a bundled dependency, please notify us once an upstream fix or advisory is available.

## License & Credits

MCast is free software licensed under the **GNU Affero General Public License v3.0 (AGPLv3)** (see `LICENSE`), developed by Ricardo Macari and derived from **AzuraCast**.
