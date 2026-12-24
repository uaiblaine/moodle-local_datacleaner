# Core's completion cache goes on answering the deleted state (LD10).
my $from = q~            \cache::make('core', 'completion')->purge();
~;
my $to = q~~;
s/\Q$from\E/$to/s;
