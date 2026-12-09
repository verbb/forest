# Styled Email Content

HTML email is styled differently from a web page. Many email clients ignore or strip a message's stylesheet, but they do respect styles written directly on each element with a `style` attribute. Writing those attributes by hand is tedious and hard to maintain, so you'll write an order notification with ordinary CSS classes and let Forest's `html_inline_css` copy the rules onto each element for you.

By the end you'll have a template that produces a complete HTML message, with a greeting in green and a styled “View your order” button, ready to hand to whatever your project already uses to send email. Forest prepares the content and leaves the sending to that existing setup.

## What You Need to Build and Send It

You'll need Forest installed in a Craft project and access to its `templates` folder. The sample uses fixed values, so you don't need an order, a field or a mail service to build and check it. To send the finished message, you'll also need an existing way to send email from a Twig template, such as a module or a plugin that lets you choose the template for its email body. Craft serves a template in the `templates` folder at the matching URL, so the template below will be available at `/emails/order-ready` on your local site, which lets you check the result in a browser.

## Capture the Message

Create `templates/emails/order-ready.twig` in your Craft project and paste in this complete template:

```twig
{% set customerName = 'Ada <Lovelace>' %}

{% set message %}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Your Order Is Ready</title>
    <style>
        .notice { color: #14532d; font-family: sans-serif; }
        .button { color: white; background-color: #14532d; padding: 12px; }
        @media (max-width: 600px) { .button { display: block; } }
    </style>
</head>
<body>
    <p class="notice">Hello {{ customerName }}, your order is ready.</p>
    <a class="button" href="https://example.com/orders">View your order</a>
</body>
</html>
{% endset %}

{{ message | html_inline_css }}
```

## How the Styles Are Inlined

The template has three parts.

The first line sets `customerName` to a sample value. It deliberately contains angle brackets, so you can confirm that a customer's name can't inject HTML into the message.

The `{% set message %}` and `{% endset %}` tags capture everything between them into the `message` variable instead of printing it. Inside, there's a complete HTML document with a `style` element in the `head`. The `.notice` rule colours the greeting and sets its font, the `.button` rule turns the link into a green button, and the `@media` rule makes the button full width on narrow screens. Twig escapes `{{ customerName }}` as the message is captured, so the name becomes `Ada &lt;Lovelace&gt;` in the HTML.

The last line passes the captured message through `html_inline_css`, which reads the rules in the `style` element and writes each one onto the elements it matches. A captured block is already marked as safe HTML, so the result prints as HTML without `raw`. The markup and CSS are written in this template, and the one inserted value was escaped when the block was captured.

## Inspect the Result

Open `/emails/order-ready` in your browser. You should see “Hello Ada &lt;Lovelace&gt;, your order is ready.” in green, followed by a green “View your order” button. The name shows its angle brackets as text, which confirms it couldn't introduce an HTML element.

Now view the page source and find the paragraph and link. Each one has gained a `style` attribute:

```html
<p class="notice" style="color: #14532d; font-family: sans-serif;">Hello Ada &lt;Lovelace&gt;, your order is ready.</p>
<a class="button" href="https://example.com/orders" style="color: white; background-color: #14532d; padding: 12px;">View your order</a>
```

The original `style` element is still in the `head`, including the `@media (max-width: 600px)` rule. A media query depends on the width of the reader's screen, so it can't be written onto an element. It stays in the stylesheet for the email clients that support it, and the inline styles cover the ones that don't.

If an element doesn't receive a style, check that its class matches the selector exactly. If a colour doesn't change, look for an inline `color` the element already had. Properties already written inline always win over stylesheet rules, even ones marked `!important`, so Forest doesn't overwrite styles you set deliberately. The [Inline CSS](../template-guides/html.md#inline-css) section of the HTML guide explains the precedence rules and input limits in more detail.

## Fill the Message From an Order

Once the sample works, replace the fixed values with your own. For example, `customerName` might come from an order or a user account. Keep printing text and attributes with Twig's normal escaping inside the captured block, as the sample does, and avoid `raw` on values that came from customers.

You can also supply CSS through `html_inline_css`'s second argument, such as `message | html_inline_css('.notice { font-size: 16px; }')`. Rules from the document's `style` elements apply first and the argument's rules follow. Keep responsive rules such as media queries in the embedded `style` element, though. Rules supplied only through the argument are inlined where possible and then discarded, so a media query placed there is lost.

Forest doesn't load linked stylesheets or images. Put the CSS in the message itself or in the second argument, and use absolute URLs, such as `https://example.com/orders`, for any links and images the recipient needs, since the email is read away from your site.

The template also works as a full Craft page template. Craft's placeholders for CSS and JavaScript registered with tags such as `{% css %}` are kept while the message is inlined, so those assets still appear in the output.

## Send and Test the Message

Point your sending setup at this template, or paste the captured block and the `html_inline_css` line into the template it already uses for the email body, then send yourself a test. Open the test in the email clients your recipients use and check the green greeting and the button. Each client supports a different set of CSS properties, and inlining can't add support a client doesn't have, so a property that works in one client may still be ignored in another.
