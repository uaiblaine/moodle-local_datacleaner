# clean.log takes the site's file permissions with their world bits.
my $from = q~            chmod($file, $CFG->filepermissions & 0660);~;
my $to = q~            chmod($file, $CFG->filepermissions);~;
s/\Q$from\E/$to/s;
