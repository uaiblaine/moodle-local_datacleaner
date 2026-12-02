# Production values are masked only when forced.
my $from = q~        return secrets::mask_setting($plugin, $configname, $value);~;
my $to = q~        return $value;~;
s/\Q$from\E/$to/s;
