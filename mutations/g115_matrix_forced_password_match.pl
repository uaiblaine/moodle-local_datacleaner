# Off production a forced password is found by its value.
my $from = q~                $redact = $forcedpassword || self::is_redacted(~;
my $to = q~                $redact = self::is_redacted(~;
s/\Q$from\E/$to/s;
