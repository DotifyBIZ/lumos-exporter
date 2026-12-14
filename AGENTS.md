# Lumos exporter: instructions for agents and contributors

## Authorship

A tool that helps write a change is not its author. Do not add a
`Co-Authored-By` trailer naming an AI model, and do not add "Generated with"
or any other agent credit to a commit, pull request, changelog entry, comment
or document. The person who directed the work is the author. CI rejects a pull
request that breaks this rule.

## Ask before changing the structure

This repository follows the 1ES content-repository preset: one directory per
item, here the plugin in `lumos-exporter/`, laid out as WordPress expects. Do
not add a top-level folder or a folder in the plugin on your own. Propose it,
show the tree, and wait for a yes.

## Git

```
flow:    <type>/… → staging → main      pull requests target staging
merge:   a merge commit                  never a squash or a rebase-merge
branch:  <type>/<short-description>     feat/export-api
commit:  <type>(<scope>): <summary>     fix(api): page media in id order
```

Types: `feat` `fix` `docs` `style` `refactor` `perf` `test` `build` `ci`
`chore` `revert`. Subjects are lowercase, imperative, at most 72 characters,
with no full stop at the end. CI checks all of it.

## The plugin

- **It only reads.** It never writes to the site's content, and its one
  option, the token's hash, is removed when the plugin is deleted.
- **The protocol is Lumos ADR 0004.** A route or field that Lumos reads is
  never renamed or removed within a protocol version; a breaking change is a
  new version (`lumos-export/v2`), served beside the old one.
- **Every route checks the token** (`Token::valid`), and the admin screen
  needs `manage_options` and a nonce.
- **It runs where old sites run:** PHP 7.4 and WordPress 6.0 at the least. No
  syntax newer than PHP 7.4, no runtime dependencies.
- The version is in the plugin header and in `Plugin::VERSION`, and the two
  match.

## Run the checks

As CI does:

```
composer install
find lumos-exporter -name '*.php' -print0 | xargs -0 -n1 php -l
vendor/bin/phpstan analyse --no-progress
```
