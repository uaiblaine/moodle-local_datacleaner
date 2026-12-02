# A backslash does not escape a quote on MySQL.
my $from = q~                $escaped = $mysql;~;
my $to = q~                $escaped = false;~;
s/\Q$from\E/$to/s;
