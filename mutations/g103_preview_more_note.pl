# The preview never says more rows match.
my $from = q~        $more = count($rows) > self::LIMIT;~;
my $to = q~        $more = false;~;
s/\Q$from\E/$to/s;
