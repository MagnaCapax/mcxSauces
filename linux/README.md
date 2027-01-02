# linux: small tools for any Linux machine

Each file here works on its own, on a server, a NAS or a desktop. None of them needs the rest of this repository.
Read a script before you run it. Each header says whether it needs root and what it changes.

| File | What it tells you | Root | Changes anything | Article |
|---|---|---|---|---|
| [`network/nicdelta.sh`](network/nicdelta.sh) | Speed in and out, and packets the network card dropped, over the last few seconds | no | no | [Server stuck at 1 Gbit on a 2.5GbE switch](https://vainamoinenpulsedmedia.substack.com/p/server-stuck-at-1-gbit-on-a-25gbe) |

Download one file:

```
curl -fLO https://raw.githubusercontent.com/MagnaCapax/mcxSauces/main/linux/network/nicdelta.sh
```

## Adding a script

1. Folder by what it looks at (`network/`, `disk/`, `web/` and so on), file name as the article prints it.
2. The header says why it exists, how to run it, whether it needs root and what it changes.
3. One new row in the table above; it gets the article link once the article is published. The code in the article and the
   file here stay the same.
4. Run it on a testing machine first, once for real and once with a wrong argument: `tests/try.sh sh linux/<folder>/<file> <argument>`.
