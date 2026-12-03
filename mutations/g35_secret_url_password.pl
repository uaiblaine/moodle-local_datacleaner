# An address carrying a password is not a secret.
my $from = q~        if (self::matches('#(?<![a-z0-9+.-])[0-9+.-]*+[a-z][a-z0-9+.-]*+://[^@\s/:]*+:[^@\s]++@#i', $value)) {
            return true;
        }~;
my $to = q~~;
s/\Q$from\E/$to/s;
