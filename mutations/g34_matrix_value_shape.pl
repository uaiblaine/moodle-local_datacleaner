# Production values are masked by name only.
my $from = q~        return self::should_redact($configname, $plugin)
            || (lib::is_production_site() && secrets::looks_secret($value));~;
my $to = q~        return self::should_redact($configname, $plugin);~;
s/\Q$from\E/$to/s;
