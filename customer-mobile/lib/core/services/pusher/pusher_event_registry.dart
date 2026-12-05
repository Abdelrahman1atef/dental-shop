import 'dart:convert';

import 'package:pusher_channels_flutter/pusher_channels_flutter.dart';

import '../../utils/log.dart';

class PusherEventRegistry {
  final Map<String, Map<String, void Function(dynamic)>> _handlers = {};

  void handle(PusherEvent event) {
    Log.debug('Global Event received: ${event.channelName}/${event.eventName}');

    final channelHandlers = _handlers[event.channelName];
    if (channelHandlers == null) {
      Log.debug("No handlers registered for channel: ${event.channelName}");
      return;
    }

    final handler = channelHandlers[event.eventName];
    if (handler == null) {
      Log.debug("No handler registered for event: ${event.eventName}");
      return;
    }

    try {
      handler(_parseData(event.data));
    } catch (e, stackTrace) {
      Log.debug("Handler execution error: $e");
      Log.debug(stackTrace.toString());
    }
  }

  void handleSubscriptionSucceeded(
    String channelName,
    dynamic data,
    String eventName,
  ) {
    Log.debug('Subscribed successfully to: $channelName');
    final handler = _handlers[channelName]?[eventName];
    handler?.call(data);
  }

  void register(
    String channelName,
    String eventName,
    void Function(dynamic) callback,
  ) {
    _handlers.putIfAbsent(channelName, () => {});
    _handlers[channelName]![eventName] = callback;
    Log.debug('Registered event handler for $channelName/$eventName');
  }

  void unregister(String channelName, String eventName) {
    _handlers[channelName]?.remove(eventName);
    Log.debug('Unregistered event handler for $channelName/$eventName');
  }

  void removeChannel(String channelName) {
    _handlers.remove(channelName);
  }

  dynamic _parseData(String? rawData) {
    if (rawData == null) return null;

    try {
      final parsedData = jsonDecode(rawData);
      Log.debug("JSON parsed successfully: $parsedData");
      return parsedData;
    } catch (e) {
      Log.debug("JSON parsing failed: $e, passing raw data to handler");
      return rawData;
    }
  }
}
