# The bytes \x80-\xff run on a name, so a dollar after one opens no quote (and the E before a quote is no prefix).
my $from = q~return strpos(self::DOLLAR_QUOTE_PREVIOUS, $char) !== false || ord($char) >= 0x80;~;
my $to = q~return strpos(self::DOLLAR_QUOTE_PREVIOUS, $char) !== false;~;
s/\Q$from\E/$to/s;
