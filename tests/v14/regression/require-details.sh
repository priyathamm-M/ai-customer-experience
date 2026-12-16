#!/bin/bash
# Sets "Ask for visitor details before chatting" on a test site: require-details.sh <site_dir> <host:port> on|off
php -r '$_SERVER["HTTP_HOST"]="'$2'"; $_SERVER["REQUEST_URI"]="/"; require "'$1'/wp-load.php"; $s=get_option("aicxa_settings"); if(!is_array($s)) $s=array(); $s["require_details"]=("'$3'"==="on"); update_option("aicxa_settings",$s);' 2>/dev/null
