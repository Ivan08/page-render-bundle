Built-in icons: one Twig template per case of `PageRender\Action\Icon` (`<name>.svg.twig`, Heroicons v2 outline, MIT).

A theme overlay (`themes/<theme>/templates/icons/<name>.svg.twig`) or the application
(`templates/bundles/PageRenderBundle/icons/<name>.svg.twig`) replaces a single icon or adds a new name (`->icon('<name>')`).
Each template outputs the whole `<svg>` and starts it with `<svg{{ page_render_attrs(attrs) }}`; the variables
(`attrs`, `name`, `class`, `label`) are described in `templates/components/icons.html.twig`.
