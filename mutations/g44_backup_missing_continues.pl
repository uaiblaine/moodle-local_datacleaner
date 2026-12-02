# A missing backup file stops the wash.
my $from = q~                clean::println(get_string('backupfilemissing', 'cleaner_orphaned_sitedata', $file->id));
                continue;~;
my $to = q~                clean::println(get_string('backupfilemissing', 'cleaner_orphaned_sitedata', $file->id));~;
s/\Q$from\E/$to/s;
