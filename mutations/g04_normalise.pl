# URLs are compared raw.
my $from = q~        $a = self::normalise_url($a);
        $b = self::normalise_url($b);
        return $a !== null && $a === $b;~;
my $to = q~        return $a !== null && $a === $b;~;
s/\Q$from\E/$to/s;
