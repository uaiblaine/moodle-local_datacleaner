# The matrix CLI prints the --force notice through the log before the safeguards decide.
my $from = q~safety_checks(false, false, $options['force']);~;
my $to = q~print_message("--force\n", true);
safety_checks(false, false, $options['force']);~;
s/\Q$from\E/$to/s;
