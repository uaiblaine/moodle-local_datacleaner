# A double-quoted name is split on its semicolon.
my $from = q~if ($char === '"' || $char === "\x60") {~;
my $to = q~if (false) {~;
s/\Q$from\E/$to/s;
