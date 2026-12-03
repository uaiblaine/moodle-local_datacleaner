# A Bearer or Basic credential is not secret.
my $from = q~        if (self::matches("#^{$credential}$#i", $value) || self::matches("#authorization\s*:\s*{$credential}#i", $value)) {
            return true;
        }~;
my $to = q~~;
s/\Q$from\E/$to/s;
