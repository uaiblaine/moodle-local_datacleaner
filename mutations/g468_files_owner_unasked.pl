# The table of the items whose files go is named on a site without it.
my $from = q~!self::has_tables($table)~;
my $to = q~false~;
s/\Q$from\E/$to/s;
