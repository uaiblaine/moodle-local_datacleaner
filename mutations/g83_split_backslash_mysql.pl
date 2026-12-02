# A backslash does not escape a quote on MySQL.
my $from = q~if ($mysql && $sql[$i] === '\\\\' && $i + 1 < $length) {~;
my $to = q~if (false) {~;
s/\Q$from\E/$to/s;
