# A dollar inside an identifier opens a quote.
my $from = q~($current === '' || !preg_match('/[' . self::DOLLAR_QUOTE_PREVIOUS . ']/', substr($current, -1)))~;
my $to = q~true~;
s/\Q$from\E/$to/s;
