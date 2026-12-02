# A MySQL backtick name takes a backslash escape.
my $from = q~if ($mysql && $char === '"' && $sql[$i] === '\\\\' && $i + 1 < $length) {~;
my $to = q~if ($mysql && $sql[$i] === '\\\\' && $i + 1 < $length) {~;
s/\Q$from\E/$to/s;
