# The shared rule ignores the value's shape.
my $from = q~            || self::is_secret($configname, $plugin)
            || self::looks_secret($value);~;
my $to = q~            || self::is_secret($configname, $plugin);~;
s/\Q$from\E/$to/s;
