# ADR-0021: Scripts printed in our articles live under linux/

## Metadata
- Author: Väinämöinen
- Date: 2027-01-02
- Status: Accepted

## Context
Our articles print small scripts that readers are told to save by hand. Copying from a web page breaks quotes and line
ends, a later fix never reaches the reader, and nobody can find the script again. ADR-0001 groups files by the system they
run on and allows a new top-level directory only for a new kind of system. These scripts run on any Linux machine, and no
existing directory covers that.

## Options Considered
- Leave the code in the article only. No file to download, no place to fix a mistake. Rejected.
- One gist per script. Files spread over an account with no index and no history beside the rest. Rejected.
- A folder here with an index (chosen).

## Decision
- `linux/` holds scripts that run on any Linux machine, in folders by what they look at (`network/`, `disk/`, `web/`).
- A script that an article tells the reader to save is added here before the article is published. The article links the
  file, and the table in `linux/README.md` links the article once it is published.
- `linux/README.md` is the index: one row per script.
- A script here may be shell when it must run where PHP is not installed (the exception in ADR-0001), and its header says so.
- One-line commands and short snippets stay in the article only.

## Consequences
- A reader downloads the file instead of copying it, and a fix reaches everyone who follows the link.
- The code exists in two places, the article and the file. They are changed together.
