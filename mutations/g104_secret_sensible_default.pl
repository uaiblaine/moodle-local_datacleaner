# An emptied admin presets list unmasks what core's default list names.
my $from = q~        if ($list === '') {
            $list = (string) self::$sensibledefault;
        }~;
my $to = q~~;
s/\Q$from\E/$to/s;
