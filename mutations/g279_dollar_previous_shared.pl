# The log's dollar-quote rule excludes the bytes \x80-\xff before a dollar, split_sql() does not.
my $from = q~const DOLLAR_QUOTE_PREVIOUS = 'A-Za-z0-9_$';~;
my $to = q~const DOLLAR_QUOTE_PREVIOUS = 'A-Za-z0-9_$\x80-\xff';~;
s/\Q$from\E/$to/s;
