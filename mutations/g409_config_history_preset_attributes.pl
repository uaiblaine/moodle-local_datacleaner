# The attributes of a deleted preset item stay (LD6).
my $from = q~                if ($table === 'adminpresets_it') {~;
my $to = q~                if (false) {~;
s/\Q$from\E/$to/s;
