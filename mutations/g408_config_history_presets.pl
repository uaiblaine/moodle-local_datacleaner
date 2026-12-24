# The saved admin presets keep the secrets (LD6).
my $from = q~        'adminpresets_it' => ['value'],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
