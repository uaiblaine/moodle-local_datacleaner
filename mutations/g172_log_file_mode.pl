# clean.log keeps the process umask.
my $from = q~        if ($created) {
            // The log names the database host and user and the SQL run: no world bit, whatever the site grants
            // its other files (core's default filepermissions is 0666).
            chmod($file, $CFG->filepermissions & 0660);
        }
~;
my $to = q~~;
s/\Q$from\E/$to/s;
