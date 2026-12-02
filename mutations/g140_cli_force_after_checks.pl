# The CLI wash prints the --force notice through the log before the safeguards decide.
my $from = q~$wouldhavedied = safety_checks($options['dryrun'], false, $options['force']);~;
my $to = q~print_message("--force\n", true);
$wouldhavedied = safety_checks($options['dryrun'], false, $options['force']);~;
s/\Q$from\E/$to/s;
