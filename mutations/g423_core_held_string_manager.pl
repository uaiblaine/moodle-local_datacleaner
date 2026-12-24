# The string manager keeps the loaders of the deleted cache configuration (LD11).
my $from = q~        get_string_manager(true);~;
my $to = q~        get_string_manager();~;
s/\Q$from\E/$to/s;
