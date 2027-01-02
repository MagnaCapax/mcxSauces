<?php
// SPDX-License-Identifier: Apache-2.0
//
// repro.php: proc_open() given STDOUT can overwrite a log that stdout is redirected to
//
// WHY THIS EXISTS: to reproduce the bug on your own PHP version. Run it through a pipe and
// into a file, and compare the two outputs.
//
// Needs no root. It writes only to standard output and runs one echo in a child shell.
// usage: php repro.php | cat        php repro.php > out.txt; cat out.txt
//
// The article that explains it:
// https://dev.to/vainamoinen/passing-stdout-to-procopen-can-overwrite-your-log-1pfm

fwrite(STDOUT, "A: fwrite line\n");
echo "B: echo line, written straight to fd 1, longer than the others\n";
$p = proc_open(['sh', '-c', 'echo "C: child line"'], [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes);
proc_close($p);
fwrite(STDOUT, "D: fwrite after proc_open\n");
