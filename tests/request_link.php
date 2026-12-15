<?php
// Run several at once by LinksTest: asks for one link, at the time given, and prints 1 if it got one
require __DIR__.'/bootstrap.php';
$links = new PoochPasswordless\Links(PoochPasswordless\Tests\TestDatabase::connect());
$links->email(str_repeat('a', 64)); // connect first
usleep((int) max(0, ((float) $argv[1] - microtime(true)) * 1e6));
echo $links->create('burst@example.com', '10.0.0.1') === null ? '0' : '1';
