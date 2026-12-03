# A double-quoted MySQL string reaches the verbose log.
my $from = q~if ($dbfamily === 'mysql') {
            return preg_replace('/"~;
my $to = q~if (false) {
            return preg_replace('/"~;
s/\Q$from\E/$to/s;
