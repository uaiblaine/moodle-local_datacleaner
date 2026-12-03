# A dollar inside an identifier opens a quote.
my $from = q~!self::runs_on_name($i > $code ? $sql[$i - 1] : $last)~;
my $to = q~true~;
s/\Q$from\E/$to/s;
