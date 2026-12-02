# A non-canonical base64 value is accepted.
my $from = q~        if ($decoded === false || base64_encode($decoded) !== $stored) {
            return null;
        }~;
my $to = q~        if ($decoded === false) {
            return null;
        }~;
s/\Q$from\E/$to/s;
