# clean.log keeps the process umask.
my $from = q%        $wanted = $CFG->filepermissions & 0660;
        if ($created || (fileperms($file) & 0777 & ~$wanted) !== 0) {
            // Silenced: on a log another user owns chmod() cannot succeed, and its warning would repeat on every append.
            @chmod($file, $wanted);
        }
%;
my $to = q%%;
s/\Q$from\E/$to/s;
