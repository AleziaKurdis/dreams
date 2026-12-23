//
//  dreamsApp.js
//
//  Created by Alezia Kurdis, December 20th, 2026.
//  Copyright 2026 Overte e.V.
//
//  Dreams (Serverless Worlds Wayfinder) discovery application for Overte.
//
//  Distributed under the Apache License, Version 2.0.
//  See the accompanying file LICENSE or http://www.apache.org/licenses/LICENSE-2.0.html
//
(function() {
    var jsMainFileName = "dreamsApp.js";
    var ROOT = Script.resolvePath('').split(jsMainFileName)[0];
    
    var APP_NAME = "DREAMS";
    var APP_URL = ROOT + "dreams.html";
    var APP_ICON_INACTIVE = ROOT + "assets/icone_dreams_inactive_white.png";
    var APP_ICON_ACTIVE = ROOT + "assets/icone_dreams_active_black.png";
    var ICON_CAPTION_COLOR = "#FFFFFF";
    var appStatus = false;
    var channel = "ak.application.dreams";
    var timestamp = 0;
    var INTERCALL_DELAY = 200; //0.2 sec
    
    var tablet = Tablet.getTablet("com.highfidelity.interface.tablet.system");

    tablet.screenChanged.connect(onScreenChanged);

    var button = tablet.addButton({
        text: APP_NAME,
        icon: APP_ICON_INACTIVE,
        activeIcon: APP_ICON_ACTIVE,
        captionColor: ICON_CAPTION_COLOR,
        sortOrder: 8
    });


    function clicked(){
        var colorCaption;
        if (appStatus === true) {
            tablet.webEventReceived.disconnect(onAppWebEventReceived);
            tablet.gotoHomeScreen();
            colorCaption = ICON_CAPTION_COLOR;
            appStatus = false;
        }else{
            //Launching the Application UI.
            tablet.gotoWebScreen(APP_URL);
            tablet.webEventReceived.connect(onAppWebEventReceived);
            colorCaption = "#000000";
            appStatus = true;
        }

        button.editProperties({
            isActive: appStatus,
            captionColor: colorCaption
        });
    }

    button.clicked.connect(clicked);

    function onAppWebEventReceived(message) {
        if (typeof message === "string") {
            var d = new Date();
            var n = d.getTime();
            var instruction = JSON.parse(message);
            if (instruction.channel === channel) {
                if (instruction.action === "TELEPORT" && (n - timestamp) > INTERCALL_DELAY) {
                    d = new Date();
                    timestamp = d.getTime();
                    if (instruction.url.length > 0) {
                        Window.location = instruction.url;
                    }
                    Script.setTimeout(function () {
                        sendCurrentLocationToUI();
                    }, 3000);
                } else if (instruction.action === "COPY_URL" && (n - timestamp) > INTERCALL_DELAY) {
                    d = new Date();
                    timestamp = d.getTime();
                    Window.copyToClipboard(instruction.url);
                    Window.displayAnnouncement("Serverless place URL copied.");
                } else if (instruction.action === "SELF_UNINSTALL" && (n - timestamp) > INTERCALL_DELAY) {
                    d = new Date();
                    timestamp = d.getTime();
                    ScriptDiscoveryService.stopScript(Script.resolvePath(''), false);
                } else if (instruction.action === "GET_CURENT_LOCATION") {
                    sendCurrentLocationToUI();
                } else if (instruction.action === "COPY_AVATAR_LOCATION" && (n - timestamp) > INTERCALL_DELAY) {
                    d = new Date();
                    timestamp = d.getTime();
                    let position = MyAvatar.feetPosition;
                    let orientation = MyAvatar.orientation;
                    let newUrl = instruction.baseUrl + "/" + position.x + "," + position.y + "," + position.z + "/" + orientation.x + "," + orientation.y + "," + orientation.z + "," + orientation.w;
                    Window.copyToClipboard(newUrl);
                    Window.displayAnnouncement("Avatar current location copied.");
                    let messageToSent = {
                        "channel": channel,
                        "action": "CURRENT_LOCATION",
                        "data": newUrl
                    };

                    tablet.emitScriptEvent(messageToSent);
                } else if (instruction.action === "RELOAD_AVATAR_LOCATION" && (n - timestamp) > INTERCALL_DELAY) {
                    d = new Date();
                    timestamp = d.getTime();
                    let position = MyAvatar.feetPosition;
                    let orientation = MyAvatar.orientation;
                    let newUrl = instruction.baseUrl + "/" + position.x + "," + position.y + "," + position.z + "/" + orientation.x + "," + orientation.y + "," + orientation.z + "," + orientation.w;
                    Window.location = newUrl;
                    Window.displayAnnouncement("Reloaded location.href to current avatar location.");
                    let messageToSent = {
                        "channel": channel,
                        "action": "CURRENT_LOCATION",
                        "data": newUrl
                    };

                    tablet.emitScriptEvent(messageToSent);
                }
            }
        }
    }

    function onScreenChanged(type, url) {
        if (type === "Web" && url.indexOf(APP_URL) !== -1) {
            colorCaption = "#000000";
            appStatus = true;
        } else {
            colorCaption = ICON_CAPTION_COLOR;
            appStatus = false;
        }
        
        button.editProperties({
            isActive: appStatus,
            captionColor: colorCaption
        });
    }

    function sendCurrentLocationToUI() {
        var currentLocationMessage = {
            "channel": channel,
            "action": "CURRENT_LOCATION",
            "data": location.href
        };

        tablet.emitScriptEvent(currentLocationMessage);
    }

    function cleanup() {

        if (appStatus) {
            tablet.gotoHomeScreen();
            tablet.webEventReceived.disconnect(onAppWebEventReceived);
        }

        tablet.screenChanged.disconnect(onScreenChanged);
        tablet.removeButton(button);
    }

    Script.scriptEnding.connect(cleanup);
}());
