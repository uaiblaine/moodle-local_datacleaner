# clean.log takes the site's file permissions with their world bits.
my $from = q~$wanted = $CFG->filepermissions & 0660;~;
my $to = q~$wanted = (int) $CFG->filepermissions;~;
s/\Q$from\E/$to/s;
