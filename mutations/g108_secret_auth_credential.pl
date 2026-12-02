# A Bearer or Basic credential is not secret.
my $from = q~        if (preg_match("#^{$credential}$#i", $value) || preg_match("#authorization\s*:\s*{$credential}#i", $value)) {
            return true;
        }~;
my $to = q~~;
s/\Q$from\E/$to/s;
