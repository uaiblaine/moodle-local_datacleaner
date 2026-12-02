# keepprofiledata is ignored.
my $from = q~        if (!$keepprofiledata) {~;
my $to = q~        if (true) {~;
s/\Q$from\E/$to/s;
