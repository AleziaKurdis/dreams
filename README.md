<p align="center">
<img src="dreamsServer/docs/images/logo_Dreams_White.png#gh-dark-mode-only" alt="Dreams - Serverless worlds addressing" width="300">
<img src="dreamsServer/docs/images/logo_Dreams_Black.png#gh-light-mode-only" alt="Dreams - Serverless worlds addressing" width="300">
</p>

# Dreams

**Dreams** is a serverless-world discovery and navigation system for [Overte](https://overte.org/).
 
<img src="dreamsServer/docs/images/info_panel_1.jpg" alt="Dreams - Navigation" width="100%">
 
<img src="dreamsServer/docs/images/info_panel_2.jpg" alt="Dreams - Discovery" width="100%">
 
<img src="dreamsServer/docs/images/dreamsAppScreen.jpg" alt="Dreams - Application" width="479px">
 
A Dream is a named destination in a serverless world. Dreams will provide a web manager for placenames, URL-based navigation to a destination, and a public API for a future in-world discovery application.

## Project layout

- `dreamsServer/` — PHP server, documentation, and documentation assets.
- `dreamsApplication/` — reserved for the future Overte client application.

The server is designed for ordinary cPanel hosting with PHP 8.2+, native HTML/CSS/JavaScript, and JSON-file storage. It does not require a database, Composer, Node.js, npm, or a build process.

## Current status

The repository foundation, JSON storage component, and initial user/placename repositories are in place. The repositories use the JSON storage layer; authentication, web management, navigation, and the public API are not implemented yet.

## Documentation

- [Architecture and project structure](dreamsServer/docs/architecture.md)
- [Data and storage contract](dreamsServer/docs/storage.md)
- [Navigation and JSON-provider contract](dreamsServer/docs/navigation.md)
- [cPanel deployment notes](dreamsServer/docs/deployment-cpanel.md)

## License

See [LICENSE](LICENSE).
