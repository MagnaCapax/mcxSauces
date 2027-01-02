<?php
/**
 * Plain-PHP test for the git hook reference-transaction: it must refuse new stash entries and new branches, and
 * must let everything else through (git gc, dropping and popping entries, deleting a branch). Uses real git in a
 * temporary directory.
 * Run: php linux/git/tests/referenceTransactionTest.php [--hook=FILE]  (exit 0 = all pass; --hook checks a copy)
 * SPDX-License-Identifier: Apache-2.0
 */
declare(strict_types=1);

$hook = __DIR__ . '/../reference-transaction';
foreach (array_slice($argv, 1) as $a) {
    if (strncmp($a, '--hook=', 7) === 0) {
        $hook = substr($a, 7);
    }
}
$dir = sys_get_temp_dir() . '/reftx-test-' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
$pass = 0;
$fail = 0;

function ok(bool $cond, string $name): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail++;
        echo "FAIL: $name\n";
    }
}

/** Run one git command in the test repository and return its exit code. */
function git(string $args): int
{
    global $dir;
    exec('git -C ' . escapeshellarg($dir . '/r') . " -c user.name=t -c user.email=t@example.com $args 2>&1", $out, $rc);
    return $rc;
}

function lines(string $args): int
{
    global $dir;
    exec('git -C ' . escapeshellarg($dir . '/r') . " $args", $out);
    return count($out);
}

/** A repository with one commit, a second branch and $stashes entries, made before the hook goes in. */
function repo(int $stashes): void
{
    global $dir, $hook;
    exec('rm -rf ' . escapeshellarg($dir . '/r') . ' && git init -q -b main ' . escapeshellarg($dir . '/r'));
    file_put_contents("$dir/r/f", "a\n");
    git('add f');
    git('commit -qm one');
    for ($i = 0; $i < $stashes; $i++) {
        file_put_contents("$dir/r/f", "s$i\n");
        git('stash push -q');
    }
    git('branch dev');
    copy($hook, "$dir/r/.git/hooks/reference-transaction");
    chmod("$dir/r/.git/hooks/reference-transaction", 0755);
}

repo(2);
ok(git('gc -q') === 0, 'git gc works with a second branch and stash entries');
ok(git('stash drop -q stash@{1}') === 0 && git('stash drop -q') === 0, 'entries can be dropped, the last one too');
repo(1);
ok(git('stash pop -q') === 0 && lines('stash list') === 0, 'an entry can be popped');
repo(1);
ok(git('stash clear') === 0 && lines('stash list') === 0, 'the stash can be cleared');

repo(0);
file_put_contents("$dir/r/f", "dirty\n");
ok(git('stash push -q') !== 0, 'a new stash entry is refused');
ok(file_get_contents("$dir/r/f") === "dirty\n" && lines('stash list') === 0, 'the refused change stays in the tree');
git('checkout -q f');
ok(git('branch feature') !== 0, 'git branch is refused');
ok(git('checkout -q -b feature2') !== 0, 'git checkout -b is refused');
ok(git('update-ref refs/heads/made HEAD') !== 0, 'update-ref of a new branch is refused');
ok(lines('for-each-ref refs/heads') === 2, 'no branch was added');
ok(git('commit -q --allow-empty -m two') === 0, 'a commit on main is allowed');
ok(git('branch -d dev') === 0, 'a branch can be deleted');

exec('rm -rf ' . escapeshellarg($dir));
echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
