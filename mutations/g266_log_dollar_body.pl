# A dollar-quoted body reaches the verbose log.
my $from = q~if ($dbfamily === 'postgres') {
            // An unclosed~;
my $to = q~if (false) {
            // An unclosed~;
s/\Q$from\E/$to/s;
