# Lists split on LF only.
my $from = q~        $items = preg_split($commas ? '/(?:,|\R)/' : '/\R/', $text);~;
my $to = q~        $items = preg_split($commas ? '/(?:,|\n)/' : '/\n/', $text);~;
s/\Q$from\E/$to/s;
