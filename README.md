# OSCam Panel

## Requirements

- Ubuntu 22.04 or newer, with root access
- OSCam with the WebIf enabled
- Open ports: 443 (panel) and 80 (certificate)

The installer adds nginx, PHP and certbot.

## Install

```sh
git clone https://github.com/didou07/oscam-panel.git
cd oscam-panel
chmod +x install.sh
sudo ./install.sh
```

Another port: `sudo ./install.sh 8443`

Sign in with `admin` / `admin`, change the password, then enter the OSCam user and password under **Settings**.
