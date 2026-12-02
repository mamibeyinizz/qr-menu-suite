#!/usr/bin/env bash
# Kullanım: encode-qm.sh <kare_klasörü> <ses_klasörü> <çıkış_klasörü>   (loudnorm 2 geçiş + alimiter, 48 kHz stereo AAC)
set -euo pipefail
F=$1; A=$2; O=$3; mkdir -p "$O"
norm() { # $1 giriş wav  $2 çıkış wav
  local j; j=$(ffmpeg -hide_banner -nostats -i "$1" -af loudnorm=I=-14:TP=-2:LRA=11:print_format=json -f null - 2>&1 | sed -n '/^{/,/^}/p')
  local mi mt ml mo; mi=$(echo "$j"|grep input_i|cut -d'"' -f4); mt=$(echo "$j"|grep input_tp|cut -d'"' -f4); ml=$(echo "$j"|grep input_lra|cut -d'"' -f4); mo=$(echo "$j"|grep input_thresh|cut -d'"' -f4)
  ffmpeg -hide_banner -loglevel error -y -i "$1" -af "loudnorm=I=-14:TP=-2:LRA=11:measured_I=$mi:measured_TP=$mt:measured_LRA=$ml:measured_thresh=$mo:linear=true,alimiter=limit=0.80:level=disabled,aresample=48000" -ar 48000 -ac 2 "$2"
}
norm "$A/mix.wav" "$A/mix_n.wav"; norm "$A/sfx.wav" "$A/sfx_n.wav"
for v in "reels:mix_n" "reels-sfx:sfx_n"; do
  name=${v%%:*}; wav=${v##*:}
  ffmpeg -hide_banner -loglevel error -y -framerate 30 -i "$F/f_%04d.png" -i "$A/$wav.wav" \
    -vf "scale=1080:1920:out_color_matrix=bt709:out_range=tv,format=yuv420p" -c:v libx264 -profile:v high -preset slow -b:v 6M -minrate 6M -maxrate 6M -bufsize 12M -x264-params nal-hrd=cbr -pix_fmt yuv420p \
    -colorspace bt709 -color_primaries bt709 -color_trc bt709 -color_range tv -r 30 -c:a aac -b:a 192k -ar 48000 -ac 2 -t 25 -movflags +faststart "$O/qr-masa-$name.mp4"
done
ls -la "$O"
