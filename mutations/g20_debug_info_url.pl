# debug_info() does not read the production URL through lib.
my $from = q~(lib::get_original_wwwroot() ?? 'none')~;
my $to = q~('none')~;
s/\Q$from\E/$to/s;
