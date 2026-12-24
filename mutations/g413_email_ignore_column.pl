# The ignore pattern is not asked of the address it would change (LD7).
my $from = q~        if (!empty($emailsuffixignore)) {~;
my $to = q~        if (!empty($emailsuffixignore) && $table === 'user') {~;
s/\Q$from\E/$to/s;
