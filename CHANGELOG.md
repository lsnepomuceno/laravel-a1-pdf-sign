# Changelog

Every release, and what it costs to move to it.

This file is the summary. The reasoning behind a change lives in
[docs/decisions/](docs/decisions/README.md), and the mechanics of upgrading
live in [UPGRADE.md](UPGRADE.md), which is where a breaking change is explained
rather than merely listed.

**Semantic versioning, and the public API is what
[docs/spec/public-api.md](docs/spec/public-api.md) says it is.** Adding to it is
a minor release; changing it is a major one.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [3.3.0] - 2026-12-09

PHP 8.6, and nothing in the adapter's own behaviour. The constraint is now
`>=8.4.1 <8.7`, the floor stays at 8.4.1, and the engine moves to signet-pdf
3.1.0, which is where the ceiling actually lives.

Nothing to do on upgrade. If you build the package in Docker, read
[UPGRADE.md](UPGRADE.md) first: the official 8.6 images dropped three things
the toolchain was relying on.

### Added

- **PHP 8.6 is supported.** The constraint is now `>=8.4.1 <8.7` and CI runs
  the suite on 8.4, 8.5 and 8.6 against Laravel 13. Nothing in `src/` changes:
  the ceiling was never this package's to choose, because it sat at `<8.6`
  while `lsnepomuceno/signet-pdf` sat there and the engine lives in that
  package. signet-pdf 3.1.0 widened it, so the lock moves to 3.1.0 and this
  ceiling follows. Three of signet-pdf's own dependencies move with it:
  `intervention/image`, `intervention/gif` and `tecnickcom/tc-lib-pdf-sign`.

  **`.docker/` has a `php86` service**, and reaching it took more than a
  version string. The 8.6 images carry no `pecl`, PEAR having been dropped,
  and neither pcov 1.0.12 nor imagick 3.8.1 compiles on 8.6, so both are built
  from a pinned commit on every version. `cli` is the threaded build from 8.6
  on, so the service asks for the `nts` tag. And `ext-mbstring` is not in the
  8.6 images at all: Laravel requires it, so the toolchain stops at the
  platform check, and Pint is a Box phar that refuses to start before a single
  test runs. The image installs it only when it is missing, because installing
  an extension the build already carries makes PHP warn at every startup.

  Two things went with this. The `php83` service is gone, since it predates the
  8.4.1 floor and could not install the package it was there to test. And the
  Compose project name is pinned, because Compose derives it from the directory
  holding the file, which is `.docker` here and `.docker` in signet-pdf too, so
  both repositories were resolving to the project `docker` and sharing these
  vendor volumes ([0005](docs/decisions/0005-php-and-laravel-floor.md)).

### Fixed

- **The documentation site leaves five `vite` advisories behind.** One high,
  three medium and one low, all of them `<= 6.4.3` and all fixed in 6.4.4.
  Dependabot cannot land it:
  `vitepress` 1.6.4 asks for `vite ^5.4.14`, so its resolver reads the 6 line
  as a conflict when the 6 line is there by an override to begin with. The
  override moves by hand, to `^6.4.6` rather than `^6.4.4`, because a separate
  advisory names 6.4.4 itself. The same change closed five of these in
  `lsnepomuceno/signet-pdf` on the same day.

  This is the site's toolchain rather than the package: `vite` is in neither
  the runtime nor the development dependencies of the library.

## [3.2.0] - 2026-09-23

The release that lets the application say which user an agent may read or
sign for.

Agents are authorised per document by the application's own gate
([0041](docs/decisions/0041-agents-are-authorised-per-document.md)).

### Added

- **Two gate abilities**, `a1-pdf-sign.agents.read` and
  `a1-pdf-sign.agents.sign`, named by `Agents\Ability`. The tools ask them before
  looking at the document, so a refusal never says whether a path exists. An
  ability the application has not defined allows, as in 3.1.0.
- **`agents.max_bytes`**, the largest document an agent may have read or
  signed. 50 MB by default, checked from the disk's metadata before a byte is
  loaded.
- `DocumentAccess::authorize()`, `allows()` and `maxBytes()`, for an
  application's own tools.
- The guide covers throttling the MCP route, and grouping the tools behind
  `laravel/mcp`'s `ToolSearch` in a server with many tools, which the package's
  own server deliberately does not do.

### Changed

- **The agent tools refuse a document over 50 MB.** Set `agents.max_bytes` to
  null to keep 3.1.0's behaviour.

## [3.1.0] - 2026-09-23

The release that lets an agent read a signed contract, and sign one with a
person watching.

AI agents can read signed documents and, with a person's approval of every
call, sign them. Everything here is additive and optional: an application that
installs neither SDK sees no difference
([0040](docs/decisions/0040-agents-read-through-mcp-and-sign-through-the-ai-sdk.md)).

### Added

- **Two read-only tools for `laravel/mcp`**, `validate_pdf_signature` and
  `list_signature_fields`, grouped in `Mcp\A1PdfSignServer` for an application
  to register in `routes/ai.php`. AI SDK agents run the same tools.
- **A signing tool for `laravel/ai`**, `sign_pdf` (`Ai\Tools\SignPdf`). Every
  call pauses for a person's approval, which cannot be switched off; the
  certificate comes from `Contracts\SigningCertificateResolver`, never from the
  model; a repeated call signs once; a signed copy never overwrites a file.
- **`Events\DocumentSignedByAgent`**, dispatched with the signing receipt once
  an agent's signature is written.
- **`agents.disks`**, **`agents.expose_registry`** and
  **`agents.idempotency.{store,ttl}`** in the config file. No disk is open by
  default, so no tool reaches anything until one is listed.
- `Exceptions\DocumentOutOfReach` and `Exceptions\SigningCertificateUnavailable`,
  both implementing `SignetException`.

### Changed

- `composer.json` suggests `laravel/ai` and `laravel/mcp`, and declares a
  `conflict` with any version of either outside `^1.0`.

### Removed

- The suggestion of `lsnepomuceno/laravel-brazilian-ceps`, which had nothing to
  do with signing.

## [3.0.0]

The release that stopped carrying its own engine.

Everything that signs, validates, reads a certificate or renders a seal is
[`lsnepomuceno/signet-pdf`](https://github.com/lsnepomuceno/signet-pdf) now,
which is the same code extracted and made framework free. What is left here is
the Laravel half, and it is a better half than it was: `Storage` disks as a
signing source, `Http::fake()` reaching the timestamp authority, and every
capability signet-pdf 3.0 grew reachable from the facade.

**Every import changes and nothing else does.** The facade, its methods, their
arguments, every config key, the artisan commands, the fake and the encryption
envelope are what they were. [UPGRADE.md](UPGRADE.md) has the table.

### Added

- **A document can be signed straight from a `Storage` disk and written back to
  one**, with no local file at either end. `fromDisk()`, `toDisk()` and
  `fromUpload()`.
- **Two-phase signing through the facade**: `prepare()` and `complete()`, where
  the private key never enters the process. The prepared signature carries no
  secret, so it survives a queue.
- **`addSignatureField()`**, placing an empty field rather than only filling one
  somebody else placed.
- **`signature.policy`** in the config file, declaring an ICP-Brasil signature
  policy: `ad-rb`, `ad-rt`, `ad-rc`, `ad-ra`, an OID, or the three fields of a
  policy from anywhere else. Naming a family resolves to the version in force.
- **`certificate.chain_paths`**, the intermediates to embed when the bundle
  carries none.
- **Three artisan commands**: `pdf:fields`, `pdf:add-field`, `pdf:extend`.
- **`assertPrepared()` and `assertCompleted()`** on the fake.
- A source is accepted wherever a path was, so a document on S3 can be
  validated without being downloaded.

### Changed

- **Every `Data`, `Enums`, `Exceptions`, `Validation`, `Signing`,
  `Certificates`, `Seal` and `Support` class moved to the
  `LSNepomuceno\Signet\` namespace.**
- The five engine contracts are signet's. `Contracts\A1PdfSign` stays.
- `EncryptedCertificate::$hashKey` is `$hash`.
- `->pdfFromDisk('s3', $path)` is `->from(A1PdfSign::fromDisk('s3', $path))`.
- `composer check` now includes type coverage, which was a CI-only gate.

### Removed

- The engine, and with it the conformance, structure, robustness and mutation
  gates that measured what it wrote. They run in signet-pdf.

### Requires

- **PHP 8.4.1**, up from 8.4.
- **`intervention/image ^4`**, up from `^3.11`, through signet-pdf. An
  application pinned to `^3` cannot install this release.

## Earlier releases

2.7.0 and before are on
[GitHub Releases](https://github.com/lsnepomuceno/laravel-a1-pdf-sign/releases),
and [UPGRADE.md](UPGRADE.md) carries the notes for every one of them.
