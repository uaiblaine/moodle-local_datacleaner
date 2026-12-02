# run_wash() always skips the stored URL.
my $from = q~        $reasons = lib::get_unsafe_reasons(!empty($options['force']));~;
my $to = q~        $reasons = lib::get_unsafe_reasons(true);~;
s/\Q$from\E/$to/s;
