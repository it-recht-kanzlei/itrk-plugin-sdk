# Description of the SDK for the transfer of legal texts

**Note:** *This document describes the PHP SDK. For a description of the XML exchange format, please read
the document [LTI XML Specification](LTI_XML_Specification.md).

IT-Recht Kanzlei uses XML files to transfer legal texts to its clients’ systems.

**Important:** The texts are transferred to the target systems exclusively via a push mechanism.
To do this, your system must provide an API endpoint that is publicly accessible.

The data is transferred to your interface via POST in XML format. The XML document is UTF-8 encoded.
Currently, the XML document can be transferred as `Content-Type: text/xml` (preferred) or alternatively
as `application/x-www-form-urlencoded` with the POST parameter `xml` (`$_POST['xml']`).

Other agreements are possible.

## Implementation and use of the PHP SDK

We offer a PHP SDK for users of our IT-Recht Kanzlei interface. The SDK is designed for easy use.
First, the two abstract methods of the class `LTIHandler` class and one of the
two authentication methods must be overwritten.

### Creation of your own LTI handler

#### preHandleRequest()

This method can be used to initialize resources or to validate preconditions
(e.g. configuration settings) that the target system has to fulfill in order to
operate.

If the required conditions are not met, you can throw an exception of type `LTIError` here,
which will be converted to a properly formatted error response.

#### Authentication methods

To ensure that the transfer of the legal texts originates from the
IT-Recht Kanzlei system, you can implement one of the following two methods.

##### isTokenValid(string $token): bool

The validity of the transmitted token must be checked here if the system is to work with a token.

The token should be generated automatically by your system. To generate a random token, you can use
the `LTI::generateToken()` method. The token should be displayed to the user of your interface so that
the user can store the token in the client portal of the IT-Recht Kanzlei.

Compare the transmitted token using `hash_equals()` instead of `==` or `===`, so the
comparison cannot be evaluated by measuring the response time.

This is the preferred authentication method.

##### validateUserPass(string $username, string $password): bool

The correctness of a transmitted user name and password must be checked here.
The username and password can be assigned by the users themselves in your plugin
or can be created by your plugin. The username and password must then be stored
in the client portal when setting up the interface.

Please inform the technical support of IT-Recht Kanzlei in advance whether the password
should be transmitted in plain text or hashed (incl. algorithm).

#### handleActionGetAccountList(): LTIAccountListResult

This function should return a list of all sales channels in your system.
An ID (`accountid`) and the name (`accountname`) must be specified for each
sales channel. In addition, a list of available target languages and countries
can be transferred for each sales channel.

Even if your system is not a multishop system, it is recommended to implement
this function to announce the supported target languages and countries of your
system. For this use case, only one sales channel needs to be specified where
the ID is specified as `0`. The account name can remain empty.

#### handleActionPush(LTIPushData $data): LTIPushResult

Once the request has been received by the plugin, the document must be
integrated into the corresponding target page. The document is processed here.
The `LTIPushData` object has getter methods for all properties of the document
that can be queried and subsequently processed.

Please refer to the Doc-Comments provided in the `LTIPushData` class for further information.

If your system is unable to process the legal text, for example because the document
is written in a language that your system does not support, please throw an exception
of type `LTIError` with the corresponding error code and an error message that allows
the user of your interface to correct the error themselves. For more details, please
read the section “Error Codes”.

##### Validation of the transmitted data

Before your `handleActionPush()` implementation is called, the SDK validates the transmitted data.
If an element does not meet the following requirements, the push is rejected with the
specified error code and your implementation is not called.

* `rechtstext_type` (error code 4): `impressum`, `agb`, `datenschutz` or `widerruf`
* `rechtstext_title` (error code 18): Plain text in a single line, no HTML tags
* `rechtstext_language` (error code 9): ISO 639-1, two lowercase letters
* `rechtstext_language_iso639_2b` (error code 9): ISO 639-2/B, three lowercase letters
* `rechtstext_country` (error code 17): ISO 3166-1 alpha-2, two uppercase letters
* `rechtstext_text` (error code 5): Plain text, no HTML tags
* `rechtstext_html` (error code 6): Basic HTML only, see `LTIHtmlValidator`
* `rechtstext_pdf` (error code 7): Base64 encoded PDF document (optional, see below)
* `rechtstext_pdf_url` (error code 7): URL from which the PDF document can be downloaded
* `rechtstext_pdf_md5hash` (error code 7): MD5 checksum of the PDF document
* `rechtstext_pdf_filenamebase_suggestion` (error code 19): Suggested file name for the PDF without file extension, only letters, digits, spaces, `-` and `_`
* `rechtstext_pdf_localized_filenamebase_suggestion` (error code 8): Suggested file name for the PDF in the language of the legal text without file extension, only letters, digits, spaces, `-` and `_`

The HTML in `rechtstext_html` is checked to ensure that it contains basic formatting only.
If it contains other elements, attributes or content, the push is rejected. For details,
please refer to the class `LTIHtmlValidator` and the
[LTI XML Specification](LTI_XML_Specification.md). You can also use `LTIHtmlValidator::validate()`
to check HTML yourself, e.g. legal texts that have been stored by an older version of your plugin.
If the HTML is not allowed, the method throws an `\InvalidArgumentException`.

If IT-Recht Kanzlei transfers a PDF version of the legal text, all `rechtstext_pdf_*` elements
are always included. If one of them is missing, the push is rejected. Only `rechtstext_pdf` is
optional: IT-Recht Kanzlei may omit this element if the XML document would otherwise become so
large that your server rejects it due to the maximum POST size. In this case, `getPdf()`
automatically downloads the PDF via `rechtstext_pdf_url`.
Currently, no PDF is transferred for the legal text type `impressum`.

The suggested file names do not contain a file extension. Please append `.pdf` yourself before
saving the file.

When the PDF file is downloaded via `rechtstext_pdf_url`, `getPdf()` verifies the
MD5 checksum. The file may not exceed 20 MB.

The PDF file is only downloaded via HTTPS with a valid certificate from the servers of IT-Recht Kanzlei (`it-recht-kanzlei.de` and
`itrk.legal` including subdomains, see `LTIPdfDownloader::ALLOWED_HOSTS`). Otherwise, anyone who
obtains the access credentials of your interface could make your server send requests to any
address, e.g. within your internal network. If you want to transfer PDFs from your own test
server during development, you can allow its host name or IP address:

```php
$lti = new \ITRechtKanzlei\LegalText\Sdk\LTI($ltiHandler, '1.2', '1.0');
// Only use this during development!
$lti->addAllowedPdfHost('test.example.com');
$lti->addAllowedPdfHost('127.0.0.1');
```

For hosts allowed this way, the security checks are relaxed: The PDF file may also be downloaded
via HTTP or via HTTPS with an invalid or self-signed certificate.

**Important:** Never use `addAllowedPdfHost()` in a production system, not even depending on a
setting. Otherwise, anyone who obtains the access credentials of your interface could make your
server send requests to the allowed hosts.

The value of `getMultiShopId()` is not validated and may be any string. Please escape
it accordingly before using it, e.g. in database queries or file paths.

By arrangement with IT-Recht Kanzlei, additional partner-specific elements that are not known
to the SDK can be transferred with a push. `LTIPushData::getXml()` gives you access to the
complete XML document and thus to these elements. The SDK does not validate them, so please
validate the values yourself. For all other elements, please use the corresponding getter
methods, they return the validated values.

### Use of the LTI class and the LTI handler you have implemented.

The class `LTI` (`LTI.php`) takes over the preprocessing of the incoming XML data,
evaluates the action to be executed and carries out most of the error handling.
This file should not be changed to ensure that the SDK remains fully functional.

The constructor of the LTI class requires three parameters.

1. An instance of your overwritten LTIHandler class
2. The version of the system that is addressed with your implementation
3. The version of your implementation in which the SDK is used

The last step is to call the `handleRequest()` method of the LTI class object.
The received XML document is passed on as a string as the parameter.

Both error handling within the SDK and the preparation of the response for the
IT-Recht Kanzlei server are handled automatically by the SDK.
The developer can ignore these aspects.

An example implementation for using the SDK can be found in the directory
[example-implementation](example-implementation).

## General

### Versioning

Requirements for the processing of version numbers by the client portal of IT-Recht Kanzlei:

* `meta_modulversion`: Assign incrementing version numbers for your
  implementation when you first create it and for each subsequent update.
* `meta_shopversion`: If possible, please also transmit a system version number
  that can be compared using comparison operators (e.g. "2.0" instead of
  "XY2" - otherwise by request). Please let us know the structure of your
  versioning scheme (e.g. "major.minor") so that we can process it correctly
  internally.

### Multishop systems

If your system is a so-called multishop system, i.e. several sales channels/services
exist under one administration interface, it is necessary that the user of your
implementation is offered a list of available sales channels/services for which
the legal texts are to be transferred in the client portal of the IT-Recht Kanzlei.

The list of sales channels is retrieved using the `handleActionGetAccountList()` function.

During the subsequent transfer of a legal text, the ID of the sales channel selected
by the user can be retrieved within the `handleActionPush()` method for multishop systems
from the `LTIPushData` object using the `getMultiShopId()` method.

### Best Practices

* Assign proper numerical, incrementing version numbers (e.g. "1.0", "1.1", "1.2", ...)
  for your module when it is first created and for each subsequent update. In
  addition to classic version numbers, the release date can also be used
  numerically here (e.g. "20230827", format YYYYMMDD). Always state the current
  version number in the documentation / installation instructions supplied with
  the module and at least in the main program file.
* Include easy-to-understand installation instructions with your module download
  or on the download page. Include special cases in your description
  (e.g. for older store versions).
* Include a description for the user of new versions of your implementation (updates)
  on how to update to the latest version (this often differs from the classic
  installation instructions), unless the update runs automatically
  (e.g. by clicking on "Update" in the store's module store).
* Include a changelog.txt or similar with new releases of your implementation (updates)
  to inform the user about the new features and bug fixes.

### Status Codes

* **success:** Everything went well. You confirm,
  * that no errors occurred when querying the version
  * that no errors occurred when querying the account list
  * that when a legal text was pushed, it was successfully published in the user's account/shop
* **error:** Regardless of the error code, the status of the error response will always be "error".

### Error Codes

The error codes are documented in the LTIError.php file. If possible, please
only use the error codes defined in the file.

Avoid using the error code 99 as much as possible.

If the authentication fails, the response does not contain any information about your
system (versions, `meta_*` elements, file paths, stack traces). For exceptions that are
not of type `LTIError`, the error message is omitted as well in this case. Therefore,
please throw an `LTIError` exception in `preHandleRequest()` if the error message should
be visible to the user, and make sure that it does not contain any confidential information.

You can define your own error codes with the number range >= 100. Please inform
IT-Recht Kanzlei of the error code and its meaning. Error codes for other generic errors
can also be added to the number range < 100 by agreement.

## Testing Tools

To test your implementation of the interface, please read the [README.md](../testSuite/README.md)
in the [testSuite](../testSuite) directory.

You can use the [LTI Test Tool](https://www.it-recht-kanzlei.de/developer/sdk.php) as a further tool for testing.
There you can enter the API URL and the authentication data for your test system and execute requests with
the legal text interface of the IT law firm.

## Integration of your system into the client portal

As soon as you have completed the integration into your system, please contact the technical support of
IT-Recht Kanzlei. The following information is required to integrate your system into the
IT-Recht Kanzlei's client portal:

* Endpoint at which your connection is accessible,
* Authentication method (token or username/password and password hash algorithm, if applicable)
* Does your system support PDF attachments

If possible, please provide the IT-Recht Kanzlei technicians with test access to your system.
This enables the creation of instructions for future users of the interface and a final quality control.

## Details of the implementation within the SDK

If you are unable to use the SDK, you will find a complete description of the XML requests
and responses, including some examples, in the document [LTI XML Specification](LTI_XML_Specification_en.md).

Further examples can be found in the directories [example-xmls](example-xmls) and
[testCases](../testSuite/testCases).
