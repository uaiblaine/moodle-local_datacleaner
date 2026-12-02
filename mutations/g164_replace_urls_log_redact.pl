# The replacement logs the URLs with their credentials.
my $from = q~            $from = \local_datacleaner\lib::redact_url((string) $orig);
            $to = \local_datacleaner\lib::redact_url((string) $new);~;
my $to = q~            $from = $orig;
            $to = $new;~;
s/\Q$from\E/$to/s;
