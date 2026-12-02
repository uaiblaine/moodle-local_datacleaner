# An unsaved suffix appends nothing.
my $from = q~$suffix = $config->emailsuffix ?? '.invalid';~;
my $to = q~$suffix = $config->emailsuffix ?? '';~;
s/\Q$from\E/$to/s;
