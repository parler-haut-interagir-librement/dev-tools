-- Run once by the MySQL image, as root, when the server starts empty. The tests' account creates the databases
-- phil_test_ and a suffix, of a checkout, a package or a ParaTest process; without it, the processes would share one.
GRANT ALL PRIVILEGES ON `phil\_test\_%`.* TO 'phil'@'%';
