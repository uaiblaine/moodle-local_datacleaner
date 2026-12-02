# The CLI wash does not check the safeguards.
my $from = q~$wouldhavedied = safety_checks($options['dryrun'], false, $options['force']);~;
my $to = q~$wouldhavedied = false;~;
s/\Q$from\E/$to/s;
