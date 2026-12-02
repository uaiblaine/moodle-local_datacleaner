# A dollar inside an identifier opens a quote.
my $from = q~($current === '' || !preg_match('/[A-Za-z0-9_$]/', substr($current, -1)))~;
my $to = q~true~;
s/\Q$from\E/$to/s;
